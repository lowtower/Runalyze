#!/usr/bin/env bash

log() {
    echo "[runalyze] $(date '+%Y-%m-%d %H:%M:%S') - $*"
}

validate_image_environment() {
    local build_environment
    if ! IFS= read -r build_environment < /usr/local/etc/runalyze-build-env; then
        log "ERROR: Missing image environment marker. Rebuild the image." >&2
        exit 1
    fi

    case "${APP_ENV:-}" in
        dev|prod) ;;
        *)
            log "ERROR: APP_ENV must be dev or prod." >&2
            exit 1
            ;;
    esac

    if [ "$APP_ENV" != "$build_environment" ]; then
        log "ERROR: APP_ENV does not match the image build environment. Rebuild the image." >&2
        exit 1
    fi
}

require_dependencies() {
    if [ ! -f vendor/autoload.php ]; then
        log "ERROR: Missing vendor/autoload.php. Rebuild the image with its Composer dependencies." >&2
        exit 1
    fi
}

runtime_directories=(
    data
    var
    data/backup-tool/backup
    data/backup-tool/import
    data/cache
    data/import
    data/poster
    data/sessions
    data/views
    var/cache
    var/cache/legacy/cache
    var/email
    var/log
    var/poster
    var/queue
    var/sessions
    public/uploads
)

create_runtime_directories() {
    mkdir -p "${runtime_directories[@]}"
}

require_writable_runtime_directories() {
    local directory
    for directory in "${runtime_directories[@]}"; do
        if [ ! -d "$directory" ] || [ ! -w "$directory" ] || [ ! -x "$directory" ]; then
            log "ERROR: Runtime directory '$directory' must be writable and accessible to www-data. Provision the volume before startup." >&2
            exit 1
        fi
    done
}

grant_runtime_permissions() {
    # Only grant permissions to runtime paths, not to the web root or source assets.
    local -a writable_paths=(data var public/uploads)

    chown -R www-data:www-data "${writable_paths[@]}" || true
    find "${writable_paths[@]}" -type d -exec chmod 2775 {} +
    find "${writable_paths[@]}" -type f -exec chmod 664 {} +

    setfacl -R -m u:www-data:rwx "${writable_paths[@]}"
    setfacl -R -m d:u:www-data:rwx "${writable_paths[@]}"
    setfacl -R -m g:www-data:rwx "${writable_paths[@]}"
    setfacl -R -m d:g:www-data:rwx "${writable_paths[@]}"
}
