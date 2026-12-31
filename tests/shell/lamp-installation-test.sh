#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

# The tracked files only, like a fresh clone.
mkdir "$tmp/source"
git ls-files -z | tar --null --files-from=- --create --file=- | tar --extract --file=- --directory="$tmp/source"

docker build --tag runalyze-ci-lamp tests/lamp
docker run --rm --mount "type=bind,source=$tmp/source,target=/source,readonly" \
    runalyze-ci-lamp bash /source/tests/lamp/install.sh

docker run --rm --mount "type=bind,source=$tmp/source,target=/source,readonly" \
    runalyze-ci-lamp bash /source/tests/lamp/installer.sh

echo 'LAMP installation checks passed.'
