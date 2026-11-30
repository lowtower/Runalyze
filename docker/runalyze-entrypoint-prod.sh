#!/usr/bin/env bash

initialize_production() {
    # Dependencies are installed during the image build. No shared readiness file
    # or development-only initialization is needed for either role.
    require_dependencies
    create_runtime_directories

    if [ "${ENTRYPOINT_ROLE}" = "app" ]; then
        grant_runtime_permissions
    fi

    log "Starting non-development role '${ENTRYPOINT_ROLE}'."
}
