#!/usr/bin/env bash

validate_production_configuration() {
    if [ "${APP_DEBUG:-}" != "0" ]; then
        log "ERROR: Production requires APP_DEBUG=0." >&2
        exit 1
    fi

    local secret="${APP_SECRET:-}"
    local password="${DATABASE_PASSWORD:-}"

    if [[ "${#secret}" -lt 32 || ! "$secret" =~ [^[:space:]] || "$secret" == "62c82650eba513817df5fe826747ec32" ]]; then
        log "ERROR: Production requires a unique APP_SECRET of at least 32 characters." >&2
        exit 1
    fi

    case "${password,,}" in
        ''|runalyze|root|password|changeme|'!changeme!'|please_change_this_secret)
            log "ERROR: Production requires a non-default DATABASE_PASSWORD." >&2
            exit 1
            ;;
    esac

    if [[ ! "$password" =~ [^[:space:]] ]]; then
        log "ERROR: Production requires a non-default DATABASE_PASSWORD." >&2
        exit 1
    fi
}

initialize_production() {
    # Dependencies are installed during the image build. No shared readiness file
    # or development-only initialization is needed for either role.
    require_dependencies
    validate_production_configuration
    case "${ENTRYPOINT_ROLE}" in
        app|worker) ;;
        *)
            log "ERROR: Unsupported production entrypoint role." >&2
            exit 1
            ;;
    esac

    umask 0027

    # Check permissions as the application user, not as the root supervisor.
    if [ "$(id -u)" = "0" ]; then
        setpriv --reuid=www-data --regid=www-data --init-groups --no-new-privs -- \
            bash -c 'source "$1"; require_writable_runtime_directories' _ \
            "${entrypoint_dir}/runalyze-entrypoint-common.sh"
    elif [ "$(id -u)" = "$(id -u www-data)" ]; then
        require_writable_runtime_directories
    else
        log "ERROR: Production must run as root or www-data." >&2
        exit 1
    fi

    log "Starting production role '${ENTRYPOINT_ROLE}'."
}
