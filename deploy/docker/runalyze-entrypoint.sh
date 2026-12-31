#!/usr/bin/env bash

set -euo pipefail

umask 0002

export LANG="${LANG:-C.UTF-8}"
export LANGUAGE="${LANGUAGE:-C.UTF-8}"
export LC_ALL="${LC_ALL:-C.UTF-8}"

cd /var/www/html

ENTRYPOINT_ROLE="${ENTRYPOINT_ROLE:-app}"

DATABASE_HOST="${DATABASE_HOST:-db}"
DATABASE_PORT="${DATABASE_PORT:-3306}"
DATABASE_NAME="${DATABASE_NAME:-runalyze}"
DATABASE_USER="${DATABASE_USER:-runalyze}"
DATABASE_PASSWORD="${DATABASE_PASSWORD:-runalyze}"

LOCK_FILE="/var/www/html/var/.entrypoint-setup.lock"
LOCK_TIMEOUT="${ENTRYPOINT_LOCK_TIMEOUT:-180}"

READY_FILE="/var/www/html/var/.entrypoint-cache-ready"
READY_TIMEOUT="${ENTRYPOINT_READY_TIMEOUT:-180}"

log() {
    echo "[runalyze] $(date '+%Y-%m-%d %H:%M:%S') - $*"
}

grant_runtime_permissions() {
    # Only grant permissions to runtime paths, not to the web root or source assets.
    local -a writable_paths=(data var)

    chown -R www-data:www-data "${writable_paths[@]}" || true
    find "${writable_paths[@]}" -type d -exec chmod 2775 {} +
    find "${writable_paths[@]}" -type f -exec chmod 664 {} +

    setfacl -R -m u:www-data:rwx "${writable_paths[@]}"
    setfacl -R -m d:u:www-data:rwx "${writable_paths[@]}"
    setfacl -R -m g:www-data:rwx "${writable_paths[@]}"
    setfacl -R -m d:g:www-data:rwx "${writable_paths[@]}"
}

# =============================================================================
# Setup-Block (only ever run by the "app" role)
# =============================================================================
setup() {
    log "Got the setup lock (PID $$). Starting the initialization ..."

    rm -f "${READY_FILE}"
    php bin/prepare-runtime-directories.php
    mkdir -p /tmp/composer-cache

    # Keep persistent runtime state; only remove regenerable caches.
    log "Cleaning caches ..."
    for dir in \
        data/cache \
        var/cache
    do
        find "$dir" -mindepth 1 -not -name ".gitignore" -not -name ".gitkeep" -delete
    done

    grant_runtime_permissions

    # The named vendor volume can outlive a branch change or the image that seeded it.
    log "Synchronizing development PHP dependencies with Composer ..."
    composer install --no-interaction --no-scripts --ignore-platform-reqs

    if [ ! -f vendor/autoload.php ] || [ ! -f vendor/autoload_runtime.php ]; then
        log "ERROR: Composer did not generate vendor/autoload.php and vendor/autoload_runtime.php." >&2
        exit 1
    fi

    # Show useful debugging info on startup.
    php -v
    composer --version

    echo ""
    log "Waiting for database ..."
    until mysqladmin ping \
        -h "${DATABASE_HOST}" \
        -P "${DATABASE_PORT}" \
        -u "${DATABASE_USER}" \
        -p"${DATABASE_PASSWORD}" \
        --silent
    do
        log "Database not ready yet ..."
        sleep 2
    done
    log "Database is ready."

    # Startup Scripts
    if [ -f "/var/www/html/bin/download-data.php" ]; then
        if ! php bin/download-data.php timezone; then
            log "WARNING: Timezone database could not be provisioned; continuing development startup."
        fi

        if ! php bin/download-data.php places; then
            log "WARNING: Place index could not be provisioned; continuing development startup."
        fi

        if ! php bin/download-data.php disposable-domains; then
            log "WARNING: Disposable email domains could not be updated; continuing development startup."
        fi
    fi

    touch "${READY_FILE}"
    log "Cache marked as ready (${READY_FILE})."
}

# -----------------------------------------------------------------------------
# Wait-only block (every role other than "app")
# -----------------------------------------------------------------------------
wait_for_cache_ready() {
    log "Role '${ENTRYPOINT_ROLE}' does not perform cache setup; waiting for the 'app' role to signal readiness ..."

    local waited=0
    while [ ! -f "${READY_FILE}" ]; do
        if [ "${waited}" -ge "${READY_TIMEOUT}" ]; then
            log "ERROR: Cache was not marked ready within ${READY_TIMEOUT}s (missing ${READY_FILE}). Is the 'app' container running and healthy?"
            exit 1
        fi

        sleep 2
        waited=$((waited + 2))
    done

    log "Cache is ready, continuing."
}

initialize() {
    mkdir -p "$(dirname "${LOCK_FILE}")"

    if [ "${ENTRYPOINT_ROLE}" = "app" ]; then
        (
            log "Waiting for the setup lock (${LOCK_FILE}) ..."
            if ! flock -w "${LOCK_TIMEOUT}" 200; then
                log "ERROR: Could not get the setup lock within ${LOCK_TIMEOUT}s."
                exit 1
            fi
            setup
        ) 200>"${LOCK_FILE}"
    else
        wait_for_cache_ready
    fi

    if [ ! -f vendor/autoload.php ] || [ ! -f vendor/autoload_runtime.php ]; then
        log "ERROR: Missing Composer autoloaders. Restart the app container to synchronize dependencies." >&2
        exit 1
    fi

    echo ""
    echo "=================================================="
    echo "RUNALYZE started"
    echo "Role        : ${ENTRYPOINT_ROLE}"
    echo "Hostname    : $(hostname)"
    echo "IPs         : $(hostname -I)"
    echo "Port        : 8080"
    echo "web-address : http://localhost:8080"
    echo "DB Host     : ${DATABASE_HOST}"
    echo "Mailpit     : http://localhost:8025"
    echo "=================================================="
    echo ""
}

initialize

exec "$@"
