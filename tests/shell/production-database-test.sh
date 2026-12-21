#!/usr/bin/env bash
set -euo pipefail

image="${1:?Specify the production app image}"
name="runalyze-db-test-$$"
tmp="$(mktemp -d)"
printf '%s\n' 'fixture-only-admin-password' > "$tmp/admin-password"
chmod 644 "$tmp/admin-password"
cleanup() {
    docker rm -f -v "$name" >/dev/null 2>&1 || true
    docker network rm "$name" >/dev/null 2>&1 || true
    rm -rf "$tmp"
}
trap cleanup EXIT

docker network create "$name" >/dev/null
docker run -d --name "$name" --network "$name" --network-alias db \
    -e MARIADB_DATABASE=runalyze_ci -e MARIADB_USER=runalyze_ci \
    -e MARIADB_PASSWORD=fixture-database-password \
    -e MARIADB_ROOT_PASSWORD=fixture-root-password \
    docker.io/library/mariadb:12.3 >/dev/null
for ((attempt=0; attempt<60; attempt++)); do
    if docker exec "$name" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then
        break
    fi
    sleep 2
done
docker exec "$name" healthcheck.sh --connect --innodb_initialized

maintenance() {
    docker run --rm --network "$name" --user www-data \
        --read-only --cap-drop ALL --security-opt no-new-privileges:true \
        --tmpfs /tmp:rw,nosuid,nodev,mode=1777 \
        --mount type=volume,target=/var/www/html/data \
        --mount type=volume,target=/var/www/html/var \
        --mount "type=bind,src=$tmp/admin-password,dst=/run/secrets/runalyze_admin_password,readonly" \
        -e RUNALYZE_ADMIN_USERNAME=operator -e RUNALYZE_ADMIN_EMAIL=operator@example.org \
        -e APP_ENV=prod -e APP_DEBUG=0 -e UPDATE_DISABLED=yes -e MAIL_LOCALDOMAIN=https://runalyze.example.invalid \
        -e APP_SECRET=fixture-secret-not-for-real-use-0123456789 \
        -e DATABASE_HOST=db -e DATABASE_PORT=3306 \
        -e DATABASE_NAME=runalyze_ci -e DATABASE_USER=runalyze_ci \
        -e DATABASE_PREFIX=runalyze_ -e DATABASE_PASSWORD=fixture-database-password \
        -e MAILER_DSN=null://null -e ENTRYPOINT_ROLE=worker \
        "$image" bash docker/prepare-production-database.sh "$1"
}

query() {
    docker exec -e MYSQL_PWD=fixture-database-password "$name" \
        mariadb --no-defaults --batch --skip-column-names \
        --user=runalyze_ci --database=runalyze_ci --execute="$1"
}

expect_failure() {
    local action="$1" expected="$2"
    if maintenance "$action" >"$tmp/error" 2>&1; then
        echo "Expected $action to fail." >&2
        exit 1
    fi
    if ! grep -Fq "$expected" "$tmp/error"; then
        cat "$tmp/error" >&2
        exit 1
    fi
}

expect_failure check 'Missing application tables or migration history'
expect_failure migrate 'Missing application tables or migration history'
query 'CREATE TABLE partial_install (id INT PRIMARY KEY)'
expect_failure install 'Installation requires an entirely empty database'
[[ "$(query 'SELECT COUNT(*) FROM partial_install')" == 0 ]]
query 'DROP TABLE partial_install'

maintenance install
[[ "$(query "SELECT COUNT(*) FROM runalyze_account WHERE username = 'operator' AND role = 2 AND activation_hash IS NULL")" == 1 ]]
# The baseline tables match the collation of their migrations.
[[ "$(query "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('runalyze_installation', 'runalyze_account_access_event') AND TABLE_COLLATION='utf8mb3_unicode_ci'")" == 2 ]]
admin_hash="$(query "SELECT password FROM runalyze_account WHERE username = 'operator'")"
[[ -n "$admin_hash" && "$admin_hash" != 'fixture-only-admin-password' ]]
maintenance check
expect_failure install 'Installation requires an entirely empty database'
[[ "$(query "SELECT password FROM runalyze_account WHERE username = 'operator'")" == "$admin_hash" ]]

query 'CREATE TABLE deployment_fixture (id INT PRIMARY KEY); INSERT INTO deployment_fixture VALUES (42)'
maintenance migrate
maintenance check
[[ "$(query 'SELECT id FROM deployment_fixture')" == 42 ]]
[[ "$(query 'SELECT COUNT(*) FROM messenger_messages')" == 0 ]]

query 'TRUNCATE TABLE runalyze_migration_versions'
expect_failure check 'Empty migration history'
expect_failure migrate 'Empty migration history'
[[ "$(query 'SELECT id FROM deployment_fixture')" == 42 ]]

echo 'Production database installation and migration checks passed.'
