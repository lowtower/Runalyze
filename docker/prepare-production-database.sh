#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html
source docker/runalyze-entrypoint-common.sh
validate_image_environment
[[ "$APP_ENV" == prod && "${APP_DEBUG:-}" == 0 ]] || { log 'ERROR: Database maintenance requires a production image and APP_DEBUG=0.' >&2; exit 1; }
[[ "$(id -u)" == "$(id -u www-data)" ]] || { log 'ERROR: Database maintenance must run as www-data.' >&2; exit 1; }

action="${1:-check}"
case "$action" in
    check|install|migrate) ;;
    *) log 'ERROR: Expected database action check, install or migrate.' >&2; exit 1 ;;
esac
prefix="${DATABASE_PREFIX:?Set DATABASE_PREFIX}"
[[ "$prefix" =~ ^[a-zA-Z0-9_]+$ && "${#prefix}" -le 40 ]] || {
    log 'ERROR: DATABASE_PREFIX must contain 1–40 letters, digits or underscores.' >&2
    exit 1
}
: "${DATABASE_HOST:?Set DATABASE_HOST}" "${DATABASE_PORT:?Set DATABASE_PORT}" "${DATABASE_NAME:?Set DATABASE_NAME}" "${DATABASE_USER:?Set DATABASE_USER}" "${DATABASE_PASSWORD:?Set DATABASE_PASSWORD}"

query() {
    MYSQL_PWD="$DATABASE_PASSWORD" mariadb --no-defaults --batch --skip-column-names \
        --connect-timeout=10 --protocol=TCP --host="$DATABASE_HOST" --port="$DATABASE_PORT" \
        --user="$DATABASE_USER" --database="$DATABASE_NAME" --execute="$1"
}

table_exists() {
    [[ "$(query "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME = '$1'")" == 1 ]]
}

require_history() {
    if ! table_exists "${prefix}account" || ! table_exists "${prefix}migration_versions"; then
        log 'ERROR: Missing application tables or migration history. Refusing to guess the database state.' >&2
        exit 1
    fi
    local count
    count="$(query "SELECT COUNT(*) FROM \`${prefix}migration_versions\`")"
    if [[ ! "$count" =~ ^[1-9][0-9]*$ ]]; then
        log 'ERROR: Empty migration history. Inspect the database before proceeding.' >&2
        exit 1
    fi
}

console() {
    php bin/console --env=prod --no-interaction "$@"
}

verify_schema() {
    require_history
    if ! table_exists messenger_messages; then
        log 'ERROR: Missing Messenger table. Run the controlled migration step.' >&2
        exit 1
    fi
    # Compare against the canonical installer table list. This does not
    # replace column/index/constraint validation or a full integration test.
    local expected table
    expected="$(sed -n 's/^CREATE TABLE IF NOT EXISTS \x60\([a-zA-Z0-9_]*\)\x60.*/\1/p' inc/install/structure.sql)"
    [[ -n "$expected" ]] || { log 'ERROR: Cannot read installer table list.' >&2; exit 1; }
    while IFS= read -r table; do
        table="${table/#runalyze_/$prefix}"
        if ! table_exists "$table"; then
            log "ERROR: Missing required table '$table'." >&2
            exit 1
        fi
    done <<< "$expected"
    console doctrine:migrations:up-to-date --fail-on-unregistered
}

first_admin_pending() {
    table_exists "${prefix}installation" &&
        table_exists "${prefix}account" &&
        [[ "$(query "SELECT COUNT(*) FROM \`${prefix}installation\` WHERE id = 1 AND pending = 1")" == 1 ]] &&
        [[ "$(query "SELECT COUNT(*) FROM \`${prefix}account\`")" == 0 ]]
}

case "$action" in
    check)
        verify_schema
        if first_admin_pending; then
            log 'ERROR: First administrator setup is pending. Complete the explicit install action.' >&2
            exit 1
        fi
        ;;
    install)
        # Never use the baseline installer against a nonempty database:
        # it imports the current schema and marks all migrations executed.
        count="$(query "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()")"
        if [[ "$count" != 0 ]] && ! first_admin_pending; then
            log 'ERROR: Installation requires an entirely empty database. Existing data was not modified.' >&2
            exit 1
        fi
        admin_options=(
            "--username=${RUNALYZE_ADMIN_USERNAME:-}"
            "--email=${RUNALYZE_ADMIN_EMAIL:-}"
            "--password-file=${RUNALYZE_ADMIN_PASSWORD_FILE:-/run/secrets/runalyze_admin_password}"
        )
        console runalyze:install:admin --validate-only "${admin_options[@]}"
        if [[ "$count" == 0 ]]; then
            console runalyze:install:database --prepare-admin
        fi
        console messenger:setup-transports
        verify_schema
        console runalyze:install:admin "${admin_options[@]}"
        ;;
    migrate)
        require_history
        status=0
        console doctrine:migrations:up-to-date --fail-on-unregistered || status=$?
        if [[ "$status" != 0 && "$status" != 1 ]]; then
            log 'ERROR: Migration history contains unavailable versions or could not be checked.' >&2
            exit 1
        fi
        console doctrine:migrations:migrate
        console messenger:setup-transports
        verify_schema
        ;;
esac

log "Database action '$action' completed."
