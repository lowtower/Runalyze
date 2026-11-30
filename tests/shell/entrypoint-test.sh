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
    env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" ENTRYPOINT_ROLE="$1" \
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

echo 'Entrypoint restart and permission-scope tests passed.'
