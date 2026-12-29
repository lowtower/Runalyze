#!/usr/bin/env bash
set -euo pipefail

# Starts the development setup with the current checkout, so data/ and var/ get new owners.
cd "$(dirname "${BASH_SOURCE[0]}")/../.."

compose=(docker compose -f docker-compose.yml)
cleanup() {
    local status=$?
    if [[ "$status" != 0 ]]; then
        "${compose[@]}" ps -a >&2 || true
        "${compose[@]}" logs --no-color --tail=60 app worker db >&2 || true
    fi
    "${compose[@]}" down --volumes --remove-orphans >&2 || true
}
trap cleanup EXIT

if [[ -n "$("${compose[@]}" ps -a -q)" ]]; then
    trap - EXIT
    echo 'The development setup already exists. This test would delete its database.' >&2
    exit 1
fi

"${compose[@]}" up -d app mailpit
for _ in {1..60}; do
    "${compose[@]}" exec -T app test -f var/.entrypoint-cache-ready && break
    sleep 2
done

console=("${compose[@]}" exec -T --user www-data app php bin/console --no-interaction)
"${console[@]}" runalyze:install:database --prepare-admin
"${console[@]}" messenger:setup-transports

export RUNALYZE_USERNAME=browser RUNALYZE_PASSWORD=browser-test-password
"${compose[@]}" exec -T --user www-data app sh -c 'cat > /tmp/password' <<< "$RUNALYZE_PASSWORD"
"${console[@]}" runalyze:install:admin --username="$RUNALYZE_USERNAME" --email=browser@example.org --password-file=/tmp/password

timeout 240 "${compose[@]}" up -d --wait --wait-timeout 180
curl --fail --silent --show-error --output /dev/null http://127.0.0.1:8080/en/login
curl --fail --silent --show-error --output /dev/null http://127.0.0.1:8025/readyz

sleep 10
worker="$("${compose[@]}" ps -q worker)"
[[ "$(docker inspect --format '{{.State.Running}} {{.RestartCount}}' "$worker")" == 'true 0' ]]
"${compose[@]}" exec -T worker sh -c 'tr "\0" " " < /proc/1/cmdline' | grep -Fq 'messenger:consume backup poster'

npx playwright test "$@"

"${compose[@]}" exec -T app composer test:setup

echo 'Development setup startup checks passed.'
