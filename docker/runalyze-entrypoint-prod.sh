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
    create_runtime_directories

    if [ "${ENTRYPOINT_ROLE}" = "app" ]; then
        grant_runtime_permissions
    fi

    log "Starting non-development role '${ENTRYPOINT_ROLE}'."
}
