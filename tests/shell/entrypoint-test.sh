#!/usr/bin/env bash
set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

php_bin="$(command -v php)"
mkdir -p "$tmp/project/bin" "$tmp/project/src/Services" "$tmp/bin"
touch "$tmp/project/bin/download-data.php"
cp "$project_dir/bin/prepare-runtime-directories.php" "$tmp/project/bin/"
cp "$project_dir/src/Services/WritableDirectories.php" "$tmp/project/src/Services/"
sed -e "s|/var/www/html|$tmp/project|g" \
    -e "s|/tmp/composer-cache|$tmp/composer-cache|g" \
    "$project_dir/deploy/docker/runalyze-entrypoint.sh" > "$tmp/runalyze-entrypoint.sh"

cat > "$tmp/bin/mock" <<'MOCK'
#!/usr/bin/env bash
set -euo pipefail
printf '%s %s\n' "${0##*/}" "$*" >> "$CALL_LOG"
if [[ "${0##*/}" == php && "${1:-}" == bin/prepare-runtime-directories.php ]]; then
    exec "$PHP_BIN" "$@"
fi
if [[ "${0##*/}" == php && "${1:-}" == bin/download-data.php && "${2:-}" == timezone ]]; then
    [[ ! -e var/.entrypoint-cache-ready ]] || touch var/worker-started-too-soon
fi
if [[ "${0##*/}" == composer && "${1:-}" == install ]]; then
    if [[ "${COMPOSER_FAIL:-0}" == 1 ]]; then exit 1; fi
    if [[ "${COMPOSER_SKIP_AUTOLOAD:-0}" == 0 ]]; then
        mkdir -p vendor
        touch vendor/autoload.php vendor/autoload_runtime.php
    fi
fi
MOCK
chmod +x "$tmp/bin/mock"
for command in chown chmod setfacl php composer mysqladmin hostname; do
    ln -s mock "$tmp/bin/$command"
done

cd "$tmp/project"
mkdir -p data/cache var/cache data/sessions var/sessions var/log public/uploads vendor
touch vendor/autoload.php vendor/autoload_runtime.php public/index.php
printf 'source\n' > public/index.php

seed_files() {
    for directory in data/cache var/cache data/sessions var/sessions var/log public/uploads; do
        printf 'marker: %s\n' "$directory" > "$directory/marker"
    done
    touch data/cache/.gitignore var/cache/.gitkeep
}

run_entrypoint() {
    env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" PHP_BIN="$php_bin" ENTRYPOINT_ROLE="$1" APP_ENV=dev \
        bash "$tmp/runalyze-entrypoint.sh" true > "$tmp/output" 2>&1 || {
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
# An existing autoloader does not mean the vendor volume matches the current lockfile.
grep -Fxq 'composer install --no-interaction --no-scripts --ignore-platform-reqs' "$tmp/calls"
assert_preserved
[[ ! -e data/cache/marker && ! -e var/cache/marker ]]
[[ -f data/cache/.gitignore && -f var/cache/.gitkeep ]]
[[ -f var/.entrypoint-cache-ready ]]
grep -Fxq 'php bin/download-data.php timezone' "$tmp/calls"
grep -Fxq 'php bin/download-data.php places' "$tmp/calls"
[[ ! -e var/worker-started-too-soon ]]
[[ -d var/tmp ]]

grep -Fxq 'chown -R www-data:www-data data var' "$tmp/calls"
grep -Eq '^chmod 2775 .*data.*var' "$tmp/calls"
grep -Eq '^chmod 664 .*data/sessions/marker' "$tmp/calls"
[[ "$(grep -c '^setfacl ' "$tmp/calls")" -eq 4 ]]
if grep -E '^(chown|chmod|setfacl) .* (public|public/[^ ]+)( |$)' "$tmp/calls"; then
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

rm vendor/autoload.php vendor/autoload_runtime.php
seed_files
: > "$tmp/calls"
run_entrypoint app
grep -Fxq 'composer install --no-interaction --no-scripts --ignore-platform-reqs' "$tmp/calls"
[[ -f vendor/autoload.php ]]

rm vendor/autoload.php vendor/autoload_runtime.php
if env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" PHP_BIN="$php_bin" ENTRYPOINT_ROLE=app APP_ENV=dev COMPOSER_SKIP_AUTOLOAD=1 \
    bash "$tmp/runalyze-entrypoint.sh" true > "$tmp/output" 2>&1; then
    echo 'Expected startup to fail if Composer does not generate an autoloader.' >&2
    exit 1
fi
grep -Fq 'Composer did not generate vendor/autoload.php' "$tmp/output"

touch vendor/autoload.php vendor/autoload_runtime.php
touch var/.entrypoint-cache-ready
if env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" PHP_BIN="$php_bin" ENTRYPOINT_ROLE=app APP_ENV=dev COMPOSER_FAIL=1 \
    bash "$tmp/runalyze-entrypoint.sh" true > "$tmp/output" 2>&1; then
    echo 'Expected startup to fail if Composer cannot synchronize an existing vendor volume.' >&2
    exit 1
fi
[[ ! -e var/.entrypoint-cache-ready ]]
# Existing legacy upload contents are preserved, but a fresh startup must
# not recreate the retired directory.
mv public/uploads "$tmp/retired-uploads"
run_entrypoint app
[[ ! -e public/uploads ]]
grep -Fxq 'marker: public/uploads' "$tmp/retired-uploads/marker"

echo 'Entrypoint restart, permission-scope, and dependency tests passed.'
