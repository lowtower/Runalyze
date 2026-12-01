#!/usr/bin/env bash
set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

chmod 0755 "$tmp"
mkdir -p "$tmp/project/"{docker,public,src,vendor,data}
cp "$project_dir/docker/"{prepare-production-permissions,runalyze-entrypoint-common}.sh "$tmp/project/docker/"
cd "$tmp/project"
touch public/index.php src/Example.php vendor/autoload.php data/timezone.sqlite
chmod 0666 public/index.php src/Example.php vendor/autoload.php
bash docker/prepare-production-permissions.sh

setpriv --reuid=www-data --regid=www-data --init-groups --no-new-privs -- bash -euc '
    source docker/runalyze-entrypoint-common.sh
    require_writable_runtime_directories
    for path in . public public/index.php src src/Example.php vendor vendor/autoload.php docker; do
        if [[ -w "$path" ]]; then
            echo "Unexpected writable application path: $path" >&2
            exit 1
        fi
    done
    [[ ! -e public/uploads ]]
    for path in data/sessions var/cache; do
        touch "$path/fixture"
        rm "$path/fixture"
    done
    [[ -r data/timezone.sqlite ]]
'
echo 'Production image ownership and runtime permissions tests passed.'
