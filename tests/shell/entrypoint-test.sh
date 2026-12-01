#!/usr/bin/env bash
set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

mkdir -p "$tmp/project" "$tmp/bin"
for script in "$project_dir"/docker/runalyze-entrypoint*.sh; do
    sed -e "s|/var/www/html|$tmp/project|g" \
        -e "s|/tmp/composer-cache|$tmp/composer-cache|g" \
        -e "s|/usr/local/etc/runalyze-build-env|$tmp/build-env|g" \
        "$script" > "$tmp/$(basename "$script")"
done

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

cat > "$tmp/bin/id" <<'MOCK'
#!/usr/bin/env bash
case "$*" in
    '-u www-data') echo 33 ;;
    '-u') echo "${TEST_UID:-0}" ;;
    *) exit 1 ;;
esac
MOCK
cat > "$tmp/bin/setpriv" <<'MOCK'
#!/usr/bin/env bash
set -euo pipefail
printf 'setpriv %s\n' "$*" >> "$CALL_LOG"
while [[ "$1" != -- ]]; do shift; done
shift
exec "$@"
MOCK
chmod +x "$tmp/bin/id" "$tmp/bin/setpriv"

printf 'dev\n' > "$tmp/build-env"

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
assert_preserved
[[ ! -e data/cache/marker && ! -e var/cache/marker ]]
[[ -f data/cache/.gitignore && -f var/cache/.gitkeep ]]
[[ -f var/.entrypoint-cache-ready ]]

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

rm vendor/autoload.php
seed_files
assert_startup_rejected() {
    local expected="$1"
    shift
    : > "$tmp/calls"
    if env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" "$@" \
        bash "$tmp/runalyze-entrypoint.sh" true > "$tmp/output" 2>&1; then
        echo "Expected startup rejection: $expected" >&2
        exit 1
    fi
    grep -Fq "$expected" "$tmp/output"
    [[ ! -s "$tmp/calls" ]]
    [[ -f data/cache/marker && -f var/cache/marker ]]
    assert_preserved
}

printf 'prod\n' > "$tmp/build-env"
for role in app worker; do
    assert_startup_rejected 'Missing vendor/autoload.php' ENTRYPOINT_ROLE="$role" APP_ENV=prod
    assert_startup_rejected 'APP_ENV must be dev or prod' ENTRYPOINT_ROLE="$role" APP_ENV=test
    assert_startup_rejected 'APP_ENV must be dev or prod' ENTRYPOINT_ROLE="$role"
    assert_startup_rejected 'APP_ENV does not match' ENTRYPOINT_ROLE="$role" APP_ENV=dev
done
printf 'dev\n' > "$tmp/build-env"
assert_startup_rejected 'APP_ENV does not match' ENTRYPOINT_ROLE=app APP_ENV=prod
rm "$tmp/build-env"
assert_startup_rejected 'Missing image environment marker' ENTRYPOINT_ROLE=app APP_ENV=dev
printf 'dev\n' > "$tmp/build-env"

: > "$tmp/calls"
run_entrypoint app
grep -Fxq 'composer install --no-interaction --ignore-platform-reqs' "$tmp/calls"
[[ -f vendor/autoload.php ]]

rm vendor/autoload.php
if env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" ENTRYPOINT_ROLE=app APP_ENV=dev COMPOSER_SKIP_AUTOLOAD=1 \
    bash "$tmp/runalyze-entrypoint.sh" true > "$tmp/output" 2>&1; then
    echo 'Expected startup to fail if Composer does not generate an autoloader.' >&2
    exit 1
fi
grep -Fq 'Composer did not generate vendor/autoload.php' "$tmp/output"

touch vendor/autoload.php
seed_files
rm -f var/.entrypoint-cache-ready var/.entrypoint-setup.lock

# The production image provisions these paths before startup.
mkdir -p data/backup-tool/backup data/backup-tool/import data/import data/poster data/views \
    var/cache/legacy/cache var/email var/poster var/queue
mkdir -p bin
for script in download-timezone-sqlite.sh download-disposable-email-domains.sh; do
    printf '#!/usr/bin/env bash\nexit 99\n' > "bin/$script"
done

printf 'prod\n' > "$tmp/build-env"
# Synthetic values only; no real credentials are used.
valid_secret=fixture-secret-not-for-real-use-0123456789
valid_password=fixture-database-password
valid_origin=https://runalyze.example.invalid

for role in app worker; do
    assert_startup_rejected 'APP_DEBUG=0' ENTRYPOINT_ROLE="$role" APP_ENV=prod
    assert_startup_rejected 'APP_DEBUG=0' ENTRYPOINT_ROLE="$role" APP_ENV=prod APP_DEBUG=1
    assert_startup_rejected 'APP_SECRET' ENTRYPOINT_ROLE="$role" APP_ENV=prod APP_DEBUG=0
    assert_startup_rejected 'APP_SECRET' ENTRYPOINT_ROLE="$role" APP_ENV=prod APP_DEBUG=0 APP_SECRET=short
    assert_startup_rejected 'APP_SECRET' ENTRYPOINT_ROLE="$role" APP_ENV=prod APP_DEBUG=0 APP_SECRET=62c82650eba513817df5fe826747ec32
    assert_startup_rejected 'DATABASE_PASSWORD' ENTRYPOINT_ROLE="$role" APP_ENV=prod APP_DEBUG=0 APP_SECRET="$valid_secret"
    for password in runalyze root password changeme short "$valid_secret" '   '; do
        assert_startup_rejected 'DATABASE_PASSWORD' ENTRYPOINT_ROLE="$role" APP_ENV=prod APP_DEBUG=0 APP_SECRET="$valid_secret" DATABASE_PASSWORD="$password"
    done
    assert_startup_rejected 'UPDATE_DISABLED=yes' ENTRYPOINT_ROLE="$role" APP_ENV=prod APP_DEBUG=0 APP_SECRET="$valid_secret" DATABASE_PASSWORD="$valid_password"
    assert_startup_rejected 'UPDATE_DISABLED=yes' ENTRYPOINT_ROLE="$role" APP_ENV=prod APP_DEBUG=0 APP_SECRET="$valid_secret" DATABASE_PASSWORD="$valid_password" UPDATE_DISABLED=no
    for url in '' http://runalyze.example.invalid https://runalyze.example.invalid/path https://runalyze.example.invalid:99999; do
        assert_startup_rejected 'MAIL_LOCALDOMAIN' ENTRYPOINT_ROLE="$role" APP_ENV=prod APP_DEBUG=0 APP_SECRET="$valid_secret" DATABASE_PASSWORD="$valid_password" UPDATE_DISABLED=yes MAIL_LOCALDOMAIN="$url"
    done
done

for role in worker app; do
    : > "$tmp/calls"
    env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" ENTRYPOINT_ROLE="$role" APP_ENV=prod \
        APP_DEBUG=0 APP_SECRET="$valid_secret" DATABASE_PASSWORD="$valid_password" UPDATE_DISABLED=yes MAIL_LOCALDOMAIN="$valid_origin" \
        bash "$tmp/runalyze-entrypoint.sh" true > "$tmp/output" 2>&1 || {
        cat "$tmp/output" >&2
        exit 1
    }
    assert_preserved
    [[ -f data/cache/marker && -f var/cache/marker ]]
    [[ ! -e var/.entrypoint-cache-ready && ! -e var/.entrypoint-setup.lock ]]
    if grep -E '^(mysqladmin|composer|php) ' "$tmp/calls"; then
        echo 'Non-development startup unexpectedly invoked a development command.' >&2
        exit 1
    fi
    if grep -E '^(chown|chmod|setfacl) ' "$tmp/calls"; then
        echo 'Production startup unexpectedly changed permissions.' >&2
        exit 1
    fi
    grep -Fq 'setpriv --reuid=www-data --regid=www-data --init-groups --no-new-privs -- bash -c' "$tmp/calls"
    if [[ "$role" == worker ]]; then
        grep -Fxq 'setpriv --reuid=www-data --regid=www-data --init-groups --no-new-privs -- true' "$tmp/calls"
    fi
done

rmdir var/queue
: > "$tmp/calls"
if env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" ENTRYPOINT_ROLE=worker APP_ENV=prod \
    APP_DEBUG=0 APP_SECRET="$valid_secret" DATABASE_PASSWORD="$valid_password" UPDATE_DISABLED=yes MAIL_LOCALDOMAIN="$valid_origin" \
    bash "$tmp/runalyze-entrypoint.sh" true > "$tmp/output" 2>&1; then
    echo 'Expected startup to reject an unprovisioned runtime directory.' >&2
    exit 1
fi
grep -Fq "Runtime directory 'var/queue'" "$tmp/output"
[[ ! -e var/queue ]]
mkdir var/queue

: > "$tmp/calls"
env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" ENTRYPOINT_ROLE=worker APP_ENV=prod TEST_UID=33 \
    APP_DEBUG=0 APP_SECRET="$valid_secret" DATABASE_PASSWORD="$valid_password" UPDATE_DISABLED=yes MAIL_LOCALDOMAIN="$valid_origin" \
    bash "$tmp/runalyze-entrypoint.sh" true > "$tmp/output" 2>&1
grep -Fxq 'setpriv --no-new-privs -- true' "$tmp/calls"

# Production startup diagnostics must not corrupt machine-readable command output.
for role in app worker; do
    env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" ENTRYPOINT_ROLE="$role" APP_ENV=prod \
        APP_DEBUG=0 APP_SECRET="$valid_secret" DATABASE_PASSWORD="$valid_password" UPDATE_DISABLED=yes MAIL_LOCALDOMAIN="$valid_origin" \
        bash "$tmp/runalyze-entrypoint.sh" printf '%s\n' '{"status":"ok"}' > "$tmp/stdout" 2> "$tmp/stderr"
    [[ "$(cat "$tmp/stdout")" == '{"status":"ok"}' ]]
    grep -Fq "Starting production role '$role'." "$tmp/stderr"
done

# Existing legacy upload contents are preserved, but a fresh startup must
# not recreate the retired directory.
mv public/uploads "$tmp/retired-uploads"
printf 'dev\n' > "$tmp/build-env"
run_entrypoint app
[[ ! -e public/uploads ]]
grep -Fxq 'marker: public/uploads' "$tmp/retired-uploads/marker"

echo 'Entrypoint restart, permission-scope, dependency and privilege tests passed.'
