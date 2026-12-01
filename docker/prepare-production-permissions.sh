#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
source docker/runalyze-entrypoint-common.sh

create_runtime_directories

# Application source and dependencies are read-only to the application user.
chown -R root:root .
chmod -R go-w .

# Retain the legacy runtime data root until its consumers are migrated.
chown -R www-data:www-data data var public/uploads
chmod -R u+rwX,go-rwx data var public/uploads
