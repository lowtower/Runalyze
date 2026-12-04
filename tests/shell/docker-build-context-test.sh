#!/usr/bin/env bash
set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

mkdir -p "$tmp/context"
cp "$project_dir/.dockerignore" "$tmp/context/"
printf 'FROM scratch\nCOPY . /context/\n' > "$tmp/context/Dockerfile"

excluded=(
    data/cache/marker
    data/cache-test/marker
    data/sessions/marker
    data/backup-tool/backup/marker
    data/backup-tool/import/marker
    data/import/marker
    data/poster/marker
    data/srtm/marker
    data/views/marker
    data/timezone.sqlite.download.fixture
    data/email/disposable-domains.txt.download.fixture
    var/log/marker
    public/uploads/marker
    .env.local
    .env.dev.local
    .env.compose.local
    .env.local.php
    data/config.yml
    config/config_test.yml
    config/secrets/prod/prod.decrypt.private.php
    auth.json
    .npmrc
    node_modules/marker
    scripts/unrelated.js
)
included=(
    .env
    .env.dev
    data/static-marker.txt
    data/timezone.sqlite
    data/email/disposable-domains.txt
    config/secrets/prod/prod.encrypt.public.php
    public/index.php
    package.json
    package-lock.json
    vite.config.ts
    assets/app.js
    scripts/build-js.js
    scripts/build-styles.js
    docker/runalyze-entrypoint.sh
)

for path in "${excluded[@]}" "${included[@]}"; do
    mkdir -p "$tmp/context/$(dirname "$path")"
    printf 'fixture\n' > "$tmp/context/$path"
done

docker build --output "type=local,dest=$tmp/output" "$tmp/context"

for path in "${excluded[@]}"; do
    if [[ -e "$tmp/output/context/$path" ]]; then
        echo "Unexpected file in build context: $path" >&2
        exit 1
    fi
done

for path in "${included[@]}"; do
    if [[ ! -f "$tmp/output/context/$path" ]]; then
        echo "Required file missing from build context: $path" >&2
        exit 1
    fi
done

echo 'Docker build context exclusions passed.'
