#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
image="${1:?Specify the already built production app image}"
docker image inspect "$image" >/dev/null

# Isolate this test from any existing development or production project.
tmp="$(mktemp -d)"
suffix="${tmp##*.}"
project="runalyze-startup-ci-$$-${suffix,,}"
tag="$project"
tagged_image="runalyze-app:$tag"
proxy_name="$project-proxy"

# The fixture file must take precedence over any inherited deployment values.
while IFS='=' read -r name value; do
    if [[ "$name" =~ ^PROD_[A-Z0-9_]+$ ]]; then
        unset "$name"
    fi
done < .env.compose.prod.example

cat > "$tmp/prod.env" <<EOF
PROD_APP_SECRET=fixture-secret-not-for-real-use-0123456789
PROD_DATABASE_PASSWORD=fixture-database-password
PROD_DB_ROOT_PASSWORD=fixture-database-root-password
PROD_PUBLIC_URL=https://runalyze.example.invalid
PROD_APP_PORT=0
PROD_IMAGE_TAG=$tag
EOF

compose=(docker compose --project-name "$project" --env-file "$tmp/prod.env" -f docker-compose.prod.yaml)
cleanup() {
    local status=$?
    if [[ "$status" != 0 ]]; then
        "${compose[@]}" ps -a >&2 || true
        "${compose[@]}" logs --no-color volume-init database-check app >&2 || true
        docker inspect --format '{{json .State}}' "$proxy_name" >&2 || true
        docker logs "$proxy_name" >&2 || true
    fi
    docker rm -f "$proxy_name" >/dev/null 2>&1 || true
    "${compose[@]}" down --volumes --remove-orphans >&2 || true
    docker image rm "$tagged_image" >/dev/null 2>&1 || true
    rm -rf "$tmp"
}
trap cleanup EXIT

docker tag "$image" "$tagged_image"
"${compose[@]}" pull db redis

container_id() {
    "${compose[@]}" ps -a -q "$1"
}

assert_completed() {
    local service="$1" expected="$2" id
    id="$(container_id "$service")"
    [[ -n "$id" ]]
    [[ "$(docker inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$id")" == "exited $expected" ]]
}

# Use the actual dependency graph, rather than invoking the scripts in
# separate docker run calls. A fresh database must block the app service.
status=0
timeout 240 "${compose[@]}" up -d --no-build --pull never app > "$tmp/blocked" 2>&1 || status=$?
if [[ "$status" != 1 ]]; then
    cat "$tmp/blocked" >&2
    echo "Expected Compose dependency failure, got status $status." >&2
    exit 1
fi
assert_completed volume-init 0
assert_completed database-check 1
"${compose[@]}" logs --no-color database-check | grep -F 'Missing application tables or migration history'
app_id="$(container_id app)"
if [[ -n "$app_id" ]]; then
    [[ "$(docker inspect --format '{{.State.Running}}' "$app_id")" == false ]]
fi

# Installation is deliberately explicit, using the same credentials, network,
# volume mounts and runtime restrictions as the actual production service.
timeout 240 "${compose[@]}" run --rm --no-deps --pull never database-check \
    bash docker/prepare-production-database.sh install
"${compose[@]}" rm -f database-check

timeout 240 "${compose[@]}" up -d --no-build --pull never app
assert_completed volume-init 0
assert_completed database-check 0
app_id="$(container_id app)"
[[ -n "$app_id" ]]
[[ "$(docker inspect --format '{{.State.Running}}' "$app_id")" == true ]]
"${compose[@]}" exec -T --user www-data app bash -euc '
    test -s data/timezone.sqlite
    test -s data/email/disposable-domains.txt
    test -w var/cache
    test -w public/uploads
    test ! -w public/index.php
'

echo 'Production Compose startup dependency checks passed.'

# Wait for the real Apache healthcheck, which uses the configured public Host.
wait_for_app() {
    local attempt
    for ((attempt=0; attempt<60; attempt++)); do
        if [[ "$(docker inspect --format '{{.State.Health.Status}}' "$app_id")" == healthy ]]; then
            return 0
        fi
        sleep 2
    done
    echo 'Apache healthcheck did not become healthy.' >&2
    return 1
}
wait_for_app

endpoint="$("${compose[@]}" port app 80)"
[[ "$endpoint" =~ ^127\.0\.0\.1:[0-9]+$ ]]
base_url="http://$endpoint"
public_host=runalyze.example.invalid

request() {
    local expected="$1" method="$2" path="$3" host="${4:-$public_host}" status
    status="$(curl --noproxy '*' --silent --show-error --connect-timeout 5 --max-time 20 \
        --request "$method" --header "Host: $host" \
        --dump-header "$tmp/headers" --output "$tmp/body" --write-out '%{http_code}' \
        "$base_url$path")"
    if [[ "$status" != "$expected" ]]; then
        printf 'Expected %s for %s %s, got %s\n' "$expected" "$method" "$path" "$status" >&2
        cat "$tmp/headers" >&2
        exit 1
    fi
}

request 302 GET /
grep -Eiq '^Location: /en/login[[:space:]]*$' "$tmp/headers"
request 200 GET /en/login
grep -Fq 'name="_username"' "$tmp/body"
grep -Fq 'name="_password"' "$tmp/body"
grep -Fq 'name="_csrf_token"' "$tmp/body"
if grep -Eiq '^(X-Powered-By|X-Debug-Token|X-Debug-Token-Link):' "$tmp/headers"; then
    echo 'Unexpected PHP or profiler response header.' >&2
    exit 1
fi

# These routes are enabled in the test environment but must not be reachable
# over HTTP in the installed production application, even with POST.
for path in /install /install/start /install/finish /update /update/start; do
    request 404 GET "$path"
    request 404 POST "$path"
done

request 400 GET /en/login unexpected.example.invalid
request 200 GET /assets/css/runalyze-style.css
grep -Eiq '^Content-Type: text/css([;[:space:]]|$)' "$tmp/headers"
[[ -s "$tmp/body" ]]

echo 'Production HTTP login, setup route, host and static asset checks passed.'

# Use a dedicated test proxy with a real, locally trusted TLS certificate.
# Its address, rather than a whole Docker network, is trusted by Symfony.
mkdir -m 0700 "$tmp/tls"
openssl req -x509 -newkey rsa:2048 -nodes -days 1 \
    -subj "/CN=$public_host" -addext "subjectAltName=DNS:$public_host" \
    -keyout "$tmp/tls/key.pem" -out "$tmp/tls/cert.pem" > /dev/null 2>&1
# The mounted private key belongs to the host test user. Root without
# DAC_OVERRIDE cannot read another user's mode-0600 key.
chmod 0600 "$tmp/tls/key.pem"
docker run -d --name "$proxy_name" --network "${project}_default" \
    --user "$(id -u):$(id -g)" \
    --publish 127.0.0.1::8443 --read-only --cap-drop ALL --security-opt no-new-privileges:true \
    --mount "type=bind,source=$tmp/tls,target=/tls,readonly" \
    --entrypoint python3 "$image" -u -c "$(cat tests/shell/production-test-proxy.py)"
[[ "$(docker inspect --format '{{.State.Running}}' "$proxy_name")" == true ]]
proxy_ip="$(docker inspect --format '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' "$proxy_name")"
[[ -n "$proxy_ip" ]]
export PROD_TRUSTED_PROXIES="$proxy_ip"

recreate_app() {
    local previous="$app_id"
    timeout 240 "${compose[@]}" up -d --no-deps --force-recreate --no-build --pull never app
    app_id="$(container_id app)"
    [[ -n "$app_id" && "$app_id" != "$previous" ]]
    wait_for_app
}

proxy_endpoint="$(docker port "$proxy_name" 8443/tcp)"
[[ "$proxy_endpoint" =~ ^127\.0\.0\.1:[0-9]+$ ]]
origin="https://$public_host"
tls_curl=(curl --noproxy '*' --silent --show-error --connect-timeout 5 --max-time 30
    --cacert "$tmp/tls/cert.pem" --connect-to "$public_host:443:$proxy_endpoint")

# Verify the TLS listener before changing the app configuration, with a
# bounded retry for container startup. Never ignore certificate errors.
"${tls_curl[@]}" --retry 10 --retry-connrefused --retry-delay 1 --retry-max-time 30 \
    --fail --output /dev/null "$origin/"
recreate_app

tls_request() {
    local expected="$1" path="$2" status
    shift 2
    status="$("${tls_curl[@]}" "$@" --dump-header "$tmp/headers" \
        --output "$tmp/body" --write-out '%{http_code}' "$origin$path")"
    if [[ "$status" != "$expected" ]]; then
        printf 'Expected HTTPS status %s for %s, got %s\n' "$expected" "$path" "$status" >&2
        cat "$tmp/headers" >&2
        exit 1
    fi
}

# The proxy must discard spoofed forwarding headers and set its own values.
tls_request 200 /en/login \
    -H 'X-Forwarded-Proto: http' -H 'X-Forwarded-Host: unexpected.example.invalid' \
    -H 'X-Forwarded-Port: 1234' -H 'Forwarded: proto=http;host=unexpected.example.invalid'
grep -Fq "<base href=\"$origin/\">" "$tmp/body"

# Create a test-only account through the existing Doctrine entity and
# registration component. The fixture is passed to the production image on
# stdin, not installed into the image or exposed through a web endpoint.
"${compose[@]}" run -T --rm --no-deps --pull never database-check php <<'PHP'
<?php
require 'vendor/autoload.php';

new Symfony\Component\Dotenv\Dotenv()->bootEnv('.env');
$kernel = new App\Kernel('prod', false);
$kernel->boot();
$manager = $kernel->getContainer()->get('doctrine')->getManager();
$account = new Runalyze\Bundle\CoreBundle\Entity\Account()
    ->setUsername('smoke_user')
    ->setMail('smoke_user@example.invalid');
$hasher = new Symfony\Component\PasswordHasher\Hasher\UserPasswordHasher(
    new Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory([
        Runalyze\Bundle\CoreBundle\Entity\Account::class => ['algorithm' => 'auto'],
    ])
);
$registration = new Runalyze\Bundle\CoreBundle\Component\Account\Registration($manager, $hasher);
$registration->setAccount($account);
$registration->setPassword('fixture-login-password');
$registration->registerAccount();
$kernel->shutdown();
PHP

# Submit the actual token rendered by the form. Symfony's stateless
# authenticate token also checks the browser's Origin/Referer.
tls_request 200 /en/login --cookie-jar "$tmp/cookies"
csrf_token="$(python3 - "$tmp/body" <<'PY'
from html.parser import HTMLParser
import sys


class TokenParser(HTMLParser):
    token = None

    def handle_starttag(self, tag, attrs):
        attributes = dict(attrs)
        if tag == 'input' and attributes.get('name') == '_csrf_token':
            self.token = attributes.get('value')


parser = TokenParser()
with open(sys.argv[1]) as page:
    parser.feed(page.read())
assert parser.token
print(parser.token)
PY
)"
credentials=(--data-urlencode '_username=smoke_user'
    --data-urlencode '_password=fixture-login-password')

# Correct credentials alone must not authenticate a cross-origin request.
tls_request 302 /en/login_check --cookie-jar "$tmp/rejected-cookies" \
    -H 'Origin: https://unexpected.example.invalid' \
    "${credentials[@]}" --data-urlencode "_csrf_token=$csrf_token"
tls_request 302 / --cookie "$tmp/rejected-cookies"
grep -Eiq '^Location: /en/login[[:space:]]*$' "$tmp/headers"

tls_request 302 /en/login_check --cookie "$tmp/cookies" --cookie-jar "$tmp/cookies" \
    -H "Origin: $origin" -H "Referer: $origin/en/login" \
    "${credentials[@]}" --data-urlencode "_csrf_token=$csrf_token" \
    --data-urlencode '_remember_me=on'

# Validate the actual Set-Cookie headers, not only the Symfony configuration.
python3 - "$tmp/headers" "$tmp/cookies" "$tmp/session-cookies" <<'PY'
from http.cookies import SimpleCookie
from pathlib import Path
import sys

cookies = SimpleCookie()
for line in Path(sys.argv[1]).read_text().splitlines():
    if line.lower().startswith('set-cookie:'):
        cookies.load(line.split(':', 1)[1].strip())

for name in ('PHPSESSID', 'REMEMBERME'):
    cookie = cookies[name]
    assert cookie.value
    assert cookie['secure'] and cookie['httponly'], name
    assert cookie['samesite'].lower() == 'lax', name

# Keep only the session cookie. Remember-me authentication must not mask
# a lost session during the subsequent container replacement.
lines = Path(sys.argv[2]).read_text().splitlines()
session_lines = [line for line in lines if line.split('\t')[-2:-1] == ['PHPSESSID']]
assert len(session_lines) == 1
assert session_lines[0].startswith('#HttpOnly_')
assert session_lines[0].split('\t')[3] == 'TRUE'
Path(sys.argv[3]).write_text('\n'.join(session_lines) + '\n')
PY

tls_request 302 / --cookie "$tmp/session-cookies"
grep -Eiq '^Location: /dashboard[[:space:]]*$' "$tmp/headers"

recreate_app
tls_request 302 / --cookie "$tmp/session-cookies"
grep -Eiq '^Location: /dashboard[[:space:]]*$' "$tmp/headers"

echo 'Production HTTPS login, CSRF, cookie and persistent session checks passed.'
