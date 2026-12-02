#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
[[ "$(id -u)" != 0 ]]
[[ "$(podman info --format '{{.Host.Security.Rootless}}')" == true ]]
podman version
podman compose version
podman unshare cat /proc/self/uid_map /proc/self/gid_map

# A separate project with disposable credentials and fresh volumes.
temporary="$(mktemp -d)"
project="runalyze-podman-ci-$$-${temporary##*.}"
project="${project,,}"
compose=(podman compose --project-name "$project" --env-file "$temporary/prod.env" -f docker-compose.prod.yaml --profile garmin)
cleanup() {
    local status=$?
    if [[ "$status" != 0 ]]; then
        "${compose[@]}" ps -a >&2 || true
        "${compose[@]}" logs --no-color volume-init database-check app worker-backup worker-poster worker-garmin db redis >&2 || true
    fi
    "${compose[@]}" down --volumes --remove-orphans >&2 || true
    rm -rf "$temporary"
}
trap cleanup EXIT
for target in app worker worker-poster worker-garmin; do
    podman image inspect "localhost/runalyze-ci-$target:prod" >/dev/null
done
# Use only the synthetic settings, not the operator's inherited environment.
for variable in ${!PROD_@}; do
    unset "$variable"
done
cat > "$temporary/prod.env" <<'ENV'
PROD_APP_SECRET=fixture-secret-not-for-real-use-0123456789
PROD_DATABASE_PASSWORD=fixture-database-password
PROD_DB_ROOT_PASSWORD=fixture-database-root-password
PROD_PUBLIC_URL=https://runalyze.example.invalid
PROD_APP_PORT=0
PROD_APP_IMAGE=localhost/runalyze-ci-app:prod
PROD_BACKUP_IMAGE=localhost/runalyze-ci-worker:prod
PROD_POSTER_IMAGE=localhost/runalyze-ci-worker-poster:prod
PROD_GARMIN_IMAGE=localhost/runalyze-ci-worker-garmin:prod
ENV

"${compose[@]}" config --quiet
"${compose[@]}" pull db redis
container_id() {
    local id
    id="$("${compose[@]}" ps -a -q "$1")"
    [[ "$id" =~ ^[0-9a-f]{12,64}$ ]]
    printf '%s\n' "$id"
}
assert_completed() {
    local id
    id="$(container_id "$1")"
    [[ "$(podman inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$id")" == "exited $2" ]]
}

# The production dependency graph must block startup on an empty database.
status=0
timeout 240 "${compose[@]}" up -d --no-build --pull never app > "$temporary/blocked" 2>&1 || status=$?
cat "$temporary/blocked"
[[ "$status" == 1 ]]
assert_completed volume-init 0
assert_completed database-check 1
"${compose[@]}" logs --no-color database-check | grep -F 'Missing application tables or migration history'
app_id="$("${compose[@]}" ps -a -q app)"
if [[ -n "$app_id" ]]; then
    [[ "$(podman inspect --format '{{.State.Running}}' "$app_id")" == false ]]
fi
echo 'Rootless Podman rejected startup against an uninstalled database.'

# Install explicitly, then start the normal app and workers with their actual CMDs.
timeout 240 "${compose[@]}" run --rm --no-deps --pull never database-check bash docker/prepare-production-database.sh install
"${compose[@]}" rm -f database-check
timeout 300 "${compose[@]}" up -d --no-build --pull never --wait --wait-timeout 180 app worker-backup worker-poster worker-garmin
assert_completed volume-init 0
assert_completed database-check 0
"${compose[@]}" exec -T --user www-data app bash -euc '
    test -s data/timezone.sqlite
    test -s data/email/disposable-domains.txt
    test -w data/sessions
    test -w var/cache
    test ! -w public/index.php
'
for service in app worker-backup worker-poster worker-garmin; do
    id="$(container_id "$service")"
    [[ "$(podman inspect --format '{{.State.Health.Status}}' "$id")" == healthy ]]
    if [[ "$service" != app ]]; then
        "${compose[@]}" exec -T "$service" bash -euc '
            [[ "$(id -u)" == "$(id -u www-data)" ]]
            grep -Eq "^CapEff:[[:space:]]+0+$" /proc/1/status
            grep -Eq "^NoNewPrivs:[[:space:]]+1$" /proc/1/status
            php /usr/local/bin/runalyze-worker-healthcheck.php
            test ! -w public/index.php
        '
    fi
    echo "Rootless Podman $service is healthy."
done
endpoint="$("${compose[@]}" port app 80)"
[[ "$endpoint" =~ ^127\.0\.0\.1:[0-9]+$ ]]
curl --noproxy '*' -fsS --max-time 20 -H 'Host: runalyze.example.invalid' "http://$endpoint/en/login" > "$temporary/login"
grep -Fq 'name="_csrf_token"' "$temporary/login"

# Keep datastores available until every application writer exits cleanly.
"${compose[@]}" stop -t 60 app worker-backup worker-poster worker-garmin
for service in app worker-backup worker-poster worker-garmin; do
    assert_completed "$service" 0
    echo "Rootless Podman $service exited 0."
done
"${compose[@]}" stop -t 60 db redis
assert_completed db 0
assert_completed redis 0
echo 'Rootless Podman production startup, volume access, health and graceful shutdown checks passed.'
