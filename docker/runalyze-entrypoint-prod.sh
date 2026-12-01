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

    if [[ "${#password}" -lt 16 || ! "$password" =~ [^[:space:]] || "$password" == "$secret" ]]; then
        log "ERROR: Production requires a non-default DATABASE_PASSWORD of at least 16 characters, distinct from APP_SECRET." >&2
        exit 1
    fi

    if [[ "${UPDATE_DISABLED:-}" != yes ]]; then
        log "ERROR: Production requires UPDATE_DISABLED=yes." >&2
        exit 1
    fi

    # A single external HTTPS origin. Subpath deployments and IPv6 literals
    # require separate proxy configuration.
    local origin="${MAIL_LOCALDOMAIN:-}"
    local port
    if [[ ! "$origin" =~ ^https://[a-zA-Z0-9][a-zA-Z0-9.-]*(:([0-9]{1,5}))?/?$ ]]; then
        log "ERROR: Production requires MAIL_LOCALDOMAIN to be an HTTPS origin (hostname and optional port)." >&2
        exit 1
    fi
    port="${BASH_REMATCH[2]}"
    if [[ -n "$port" ]] && (( 10#$port < 1 || 10#$port > 65535 )); then
        log "ERROR: Invalid port in MAIL_LOCALDOMAIN." >&2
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
