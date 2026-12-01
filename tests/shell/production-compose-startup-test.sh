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
    fi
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
