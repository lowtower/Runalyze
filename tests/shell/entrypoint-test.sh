#!/usr/bin/env bash
set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

mkdir -p "$tmp/project" "$tmp/bin"
sed -e "s|/var/www/html|$tmp/project|g" \
    -e "s|/tmp/composer-cache|$tmp/composer-cache|g" \
    "$project_dir/docker/runalyze-entrypoint.sh" > "$tmp/entrypoint.sh"

cat > "$tmp/bin/mock" <<'MOCK'
#!/usr/bin/env bash
set -euo pipefail
printf '%s %s\n' "${0##*/}" "$*" >> "$CALL_LOG"
if [[ "${0##*/}" == composer && "${1:-}" == install ]]; then
    if [[ "${COMPOSER_SKIP_AUTOLOAD:-0}" == 0 ]]; then
        mkdir -p vendor
        touch vendor/autoload.php
    fi
fi
MOCK
chmod +x "$tmp/bin/mock"
for command in chown chmod setfacl php composer mysqladmin hostname; do
    ln -s mock "$tmp/bin/$command"
done

cd "$tmp/project"
mkdir -p data/cache var/cache data/sessions var/sessions var/log public/uploads vendor
touch vendor/autoload.php public/index.php
printf 'source\n' > public/index.php

seed_files() {
    for directory in data/cache var/cache data/sessions var/sessions var/log public/uploads; do
        printf 'marker: %s\n' "$directory" > "$directory/marker"
    done
    touch data/cache/.gitignore var/cache/.gitkeep
}

run_entrypoint() {
    env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" ENTRYPOINT_ROLE="$1" APP_ENV=dev \
        bash "$tmp/entrypoint.sh" true > "$tmp/output" 2>&1 || {
        cat "$tmp/output" >&2
        exit 1
    }
}

assert_preserved() {
    for directory in data/sessions var/sessions var/log public/uploads; do
        grep -Fxq "marker: $directory" "$directory/marker"
    done
    grep -Fxq source public/index.php
}

seed_files
: > "$tmp/calls"
run_entrypoint app
assert_preserved
[[ ! -e data/cache/marker && ! -e var/cache/marker ]]
[[ -f data/cache/.gitignore && -f var/cache/.gitkeep ]]
[[ -f var/.entrypoint-cache-ready ]]

grep -Fxq 'chown -R www-data:www-data data var public/uploads' "$tmp/calls"
grep -Fxq 'chmod 2775 data var public/uploads' "$tmp/calls" || grep -Eq '^chmod 2775 .*public/uploads' "$tmp/calls"
grep -Fxq 'chmod 664 public/uploads/marker' "$tmp/calls" || grep -Eq '^chmod 664 .*public/uploads/marker' "$tmp/calls"
[[ "$(grep -c '^setfacl ' "$tmp/calls")" -eq 4 ]]
if grep -E '^(chown|chmod|setfacl) .* (public|public/index\.php)( |$)' "$tmp/calls"; then
    echo 'Unexpected permission change outside the writable paths.' >&2
    exit 1
fi

seed_files
: > "$tmp/calls"
run_entrypoint worker
assert_preserved
[[ -f data/cache/marker && -f var/cache/marker ]]
if grep -E '^(chown|chmod|setfacl|mysqladmin|composer|php) ' "$tmp/calls"; then
    echo 'Worker unexpectedly performed app initialization.' >&2
    exit 1
fi

run_entrypoint app
assert_preserved
[[ ! -e data/cache/marker && ! -e var/cache/marker ]]

rm vendor/autoload.php
seed_files
for role in app worker; do
    for environment in prod test ''; do
        : > "$tmp/calls"
        if env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" ENTRYPOINT_ROLE="$role" APP_ENV="$environment" \
            bash "$tmp/entrypoint.sh" true > "$tmp/output" 2>&1; then
            echo "Missing dependencies unexpectedly accepted: $role / $environment" >&2
            exit 1
        fi
        grep -Fq 'Missing vendor/autoload.php' "$tmp/output"
        [[ ! -s "$tmp/calls" ]]
        [[ -f data/cache/marker && -f var/cache/marker ]]
        assert_preserved
    done
done

: > "$tmp/calls"
run_entrypoint app
grep -Fxq 'composer install --no-interaction --ignore-platform-reqs' "$tmp/calls"
[[ -f vendor/autoload.php ]]

rm vendor/autoload.php
if env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" ENTRYPOINT_ROLE=app APP_ENV=dev COMPOSER_SKIP_AUTOLOAD=1 \
    bash "$tmp/entrypoint.sh" true > "$tmp/output" 2>&1; then
    echo 'Expected startup to fail if Composer does not generate an autoloader.' >&2
    exit 1
fi
grep -Fq 'Composer did not generate vendor/autoload.php' "$tmp/output"

echo 'Entrypoint restart, permission-scope and dependency tests passed.'
