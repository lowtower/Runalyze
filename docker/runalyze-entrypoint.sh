#!/usr/bin/env bash

set -euo pipefail

umask 0002

export LANG="${LANG:-C.UTF-8}"
export LANGUAGE="${LANGUAGE:-C.UTF-8}"
export LC_ALL="${LC_ALL:-C.UTF-8}"

cd /var/www/html

ENTRYPOINT_ROLE="${ENTRYPOINT_ROLE:-app}"

entrypoint_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
source "${entrypoint_dir}/runalyze-entrypoint-common.sh"

validate_image_environment

if [ "${APP_ENV:-}" = "dev" ]; then
    source "${entrypoint_dir}/runalyze-entrypoint-dev.sh"
    initialize_development
else
    source "${entrypoint_dir}/runalyze-entrypoint-prod.sh"
    initialize_production

    if [ "${ENTRYPOINT_ROLE}" = "worker" ]; then
        export HOME=/var/www/html/var
        rm -f /tmp/runalyze-worker-ready
        if [ "$(id -u)" = "0" ]; then
            exec setpriv --reuid=www-data --regid=www-data --init-groups --no-new-privs -- "$@"
        fi
        exec setpriv --no-new-privs -- "$@"
    fi
fi

exec "$@"
