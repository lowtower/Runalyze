#!/usr/bin/env bash
set -euo pipefail

# Uses the already built production images runalyze-ci-*:prod.
source_file="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)/docker/self-hosting/docker-compose.yaml"
tmp="$(mktemp -d)"
suffix="${tmp##*.}"
project="runalyze-self-hosting-ci-$$-${suffix,,}"
port=18080

# Like a user: one file in an empty directory. A release contains the image references.
sed -E \
    -e 's|\$\{RUNALYZE_APP_IMAGE:[^}]*\}|runalyze-ci-app:prod|' \
    -e 's|\$\{RUNALYZE_BACKUP_IMAGE:[^}]*\}|runalyze-ci-worker:prod|' \
    -e 's|\$\{RUNALYZE_POSTER_IMAGE:[^}]*\}|runalyze-ci-worker-poster:prod|' \
    -e "s|localhost:8080|localhost:$port|; s|127\.0\.0\.1:8080:80|127.0.0.1:$port:80|" \
    -e 's|(OPENWEATHERMAP_API_KEY): ""|\1: fixture-provider-key|' \
    "$source_file" > "$tmp/docker-compose.yaml"
cd "$tmp"

compose=(docker compose --project-name "$project")
cleanup() {
    local status=$?
    if [[ "$status" != 0 ]]; then
        "${compose[@]}" ps -a >&2 || true
        "${compose[@]}" logs --no-color --tail=80 >&2 || true
    fi
    "${compose[@]}" down --volumes --remove-orphans >&2 || true
    rm -rf "$tmp"
}
trap cleanup EXIT

start() {
    timeout 420 "${compose[@]}" up -d --wait --wait-timeout 360 app worker-backup worker-poster
}

query() {
    "${compose[@]}" exec -T db bash -euc '
        MYSQL_PWD="$(cat /run/runalyze-secrets/database_password)" mariadb --batch --skip-column-names \
            --user=runalyze --database=runalyze --execute="$1"
    ' _ "$1"
}

secret_checksums() {
    "${compose[@]}" exec -T db bash -euc 'cd /run/runalyze-secrets; sha256sum app_secret database_password database_root_password'
}

assert_exit_code() {
    [[ "$(docker inspect --format '{{.State.ExitCode}}' "$("${compose[@]}" ps -a -q "$1")")" == "$2" ]]
}

login_page_status() {
    curl --noproxy '*' --silent --show-error --max-time 30 --output "$tmp/login" --write-out '%{http_code}' \
        "http://localhost:$port/en/login"
}

start
[[ "$(login_page_status)" == 200 ]]
grep -q 'name="_password"' "$tmp/login"
[[ "$(query 'SELECT COUNT(*) FROM runalyze_account')" == 0 ]]

checksums="$(secret_checksums)"
[[ "$(cut -d ' ' -f 1 <<< "$checksums" | sort -u | wc -l)" == 3 ]]
"${compose[@]}" exec -T --user www-data app bash -euc '
    [[ -r /run/runalyze-secrets/app_secret && ! -r /run/runalyze-secrets/database_root_password ]]
    [[ ! -w /run/runalyze-secrets/app_secret ]]
    [[ "$OPENWEATHERMAP_API_KEY" == fixture-provider-key ]]
'
for service in worker-backup worker-poster db redis; do
    if docker inspect "$("${compose[@]}" ps -q "$service")" | grep -Fq fixture-provider-key; then
        echo "Unexpected provider key in $service." >&2
        exit 1
    fi
done
if "${compose[@]}" logs --no-color > "$tmp/logs" 2>&1 && grep -Fq fixture-provider-key "$tmp/logs"; then
    echo 'Unexpected provider key in the logs.' >&2
    exit 1
fi
while IFS= read -r secret; do
    if grep -Fq "$secret" "$tmp/logs"; then
        echo 'Unexpected secret in the logs.' >&2
        exit 1
    fi
done < <("${compose[@]}" exec -T db bash -euc 'for file in /run/runalyze-secrets/*; do cat "$file"; echo; done')

# Recreating the containers keeps secrets, database and files.
query 'CREATE TABLE persistence_fixture (id INT PRIMARY KEY); INSERT INTO persistence_fixture VALUES (42)'
"${compose[@]}" exec -T --user www-data app bash -euc 'echo fixture > data/import/persistence-fixture'
"${compose[@]}" down
start
[[ "$(login_page_status)" == 200 ]]
[[ "$(secret_checksums)" == "$checksums" ]]
[[ "$(query 'SELECT id FROM persistence_fixture')" == 42 ]]
"${compose[@]}" exec -T app grep -Fxq fixture data/import/persistence-fixture

# A database with an unknown state stops the start and stays unchanged.
query 'RENAME TABLE runalyze_migration_versions TO hidden_migration_versions'
"${compose[@]}" down
if start > "$tmp/output" 2>&1; then
    echo 'Expected the start to stop at the incomplete database.' >&2
    exit 1
fi
assert_exit_code database-setup 1
"${compose[@]}" logs --no-color database-setup | grep -F 'Missing application tables or migration history'
[[ "$(query 'SELECT id FROM persistence_fixture')" == 42 ]]
query 'RENAME TABLE hidden_migration_versions TO runalyze_migration_versions'

# Missing secrets of an existing database are never replaced.
"${compose[@]}" down
docker volume rm "${project}_secrets" >/dev/null
if start > "$tmp/output" 2>&1; then
    echo 'Expected the start to stop at the missing secrets.' >&2
    exit 1
fi
assert_exit_code secrets 1
"${compose[@]}" logs --no-color secrets | grep -F 'for an existing database'

echo 'Self-hosting installation from a single file passed.'
