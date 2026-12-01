#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
environment="${1:?Usage: compose.sh PRIVATE_ENV_FILE [COMPOSE_ARGUMENTS...]}"
shift
environment="$(realpath "$environment")"
[[ -f "$environment" ]] || { echo 'Missing private environment file.' >&2; exit 1; }

# Reject inherited or private overrides of the release identity. Compose
# gives the shell environment precedence over its interpolation files.
for variable in PROD_APP_IMAGE PROD_BACKUP_IMAGE PROD_POSTER_IMAGE PROD_GARMIN_IMAGE; do
    if [[ -v "$variable" ]]; then
        echo "Unset inherited $variable before using the release." >&2
        exit 1
    fi
done
if grep -Eq '^[[:space:]]*(export[[:space:]]+)?PROD_(APP|BACKUP|POSTER|GARMIN)_IMAGE([[:space:]]*=|[[:space:]]*$)' "$environment"; then
    echo 'Private environment must not define release image references.' >&2
    exit 1
fi

(
    cd "$root"
    sha256sum --strict --check SHA256SUMS >&2
)
# Compose options that could replace the verified inputs are not supported.
for argument in "$@"; do
    case "$argument" in
        -f*|--file*|--env-file*|--project-directory*|--build|build)
            echo "Unsupported release Compose argument: $argument" >&2
            exit 2
            ;;
    esac
done

# Explicit file selection prevents loading development overrides.
engine="${RUNALYZE_CONTAINER_ENGINE:-docker}"
case "$engine" in
    docker|podman) ;;
    *) echo 'Select docker or podman.' >&2; exit 2 ;;
esac
exec "$engine" compose --env-file "$environment" --env-file "$root/release.env" -f "$root/docker-compose.prod.yaml" "$@"
