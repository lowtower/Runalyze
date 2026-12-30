#!/usr/bin/env bash
set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

mkdir -p "$tmp/project/deploy/docker" "$tmp/project/migrations" "$tmp/bin"
cp "$project_dir/deploy/docker/setup-test-db.sh" "$tmp/project/deploy/docker/"
touch "$tmp/project/migrations/structure.sql"

cat > "$tmp/bin/mock" <<'MOCK'
#!/usr/bin/env bash
set -euo pipefail
printf '%s %s\n' "${0##*/}" "$*" >> "$CALL_LOG"
if [[ "${0##*/}" == php ]]; then
    printf "env %s %s %s %s token '%s'\n" "$DB_TEST_HOST" "$DB_TEST_PORT" "$DB_UNITTEST_NAME" "$DB_TEST_EMPTY_NAME" "${TEST_TOKEN:-}" >> "$CALL_LOG"
fi
if [[ "${0##*/}" == mysqladmin ]]; then
    exit "${PING_EXIT:-0}"
fi
MOCK
chmod +x "$tmp/bin/mock"
for command in mysqladmin mysql php; do
    ln -s mock "$tmp/bin/$command"
done
printf '#!/usr/bin/env bash\necho 3\n' > "$tmp/bin/nproc"
chmod +x "$tmp/bin/nproc"

run_setup() {
    : > "$tmp/calls"
    env -i PATH="$tmp/bin:$PATH" CALL_LOG="$tmp/calls" "$@" \
        bash "$tmp/project/deploy/docker/setup-test-db.sh" > "$tmp/output" 2>&1
}

assert_rejected() {
    local expected="$1"
    shift
    if run_setup "$@"; then
        echo "Expected setup to reject: $*" >&2
        exit 1
    fi
    grep -Fq "$expected" "$tmp/output"
    if [[ -s "$tmp/calls" ]]; then
        echo "Unexpected external command before validation: $*" >&2
        cat "$tmp/calls" >&2
        exit 1
    fi
}

assert_rejected 'Refusing to recreate test databases' DB_TEST_HOST=db
assert_rejected 'must contain only letters' 'DB_UNITTEST_NAME=invalid-name'
assert_rejected 'must contain only letters' 'DB_TEST_EMPTY_NAME=invalid name'
assert_rejected 'must be distinct' DB_UNITTEST_NAME=same DB_TEST_EMPTY_NAME=same
assert_rejected 'must be distinct' DB_UNITTEST_NAME=runalyze
assert_rejected 'must be distinct' DATABASE_NAME=custom DB_TEST_EMPTY_NAME=custom
assert_rejected 'must be distinct' TEST_PROCESSES=1 DB_UNITTEST_NAME=custom DB_TEST_EMPTY_NAME=custom1
assert_rejected 'must be distinct' TEST_PROCESSES=1 DATABASE_NAME=custom_unit1 DB_UNITTEST_NAME=custom_unit
assert_rejected 'must be distinct' TEST_PROCESSES=1 DATABASE_NAME=CUSTOM_UNIT1 DB_UNITTEST_NAME=custom_unit
assert_rejected 'must not exceed 64' TEST_PROCESSES=1 "DB_UNITTEST_NAME=$(printf '%064d' 0)"

assert_rejected 'Test database user must contain only letters' "DB_TEST_USER=bad'user"
assert_rejected 'Test process count' TEST_PROCESSES=-1


if run_setup PING_EXIT=1 DB_WAIT_TIMEOUT=0 DB_HOST=db DB_PORT=3307; then
    echo 'Expected setup to fail when the test database is unavailable.' >&2
    exit 1
fi
grep -Fq 'MySQL at db-test:3306 did not answer' "$tmp/output"
grep -Fq 'mysqladmin ping -hdb-test -P3306' "$tmp/calls"
[[ "$(wc -l < "$tmp/calls")" -eq 1 ]]

run_setup TEST_PROCESSES=0 DB_TEST_HOST=127.0.0.1 DB_TEST_PORT=3308 DB_UNITTEST_NAME=custom_unit DB_TEST_EMPTY_NAME=custom_empty
grep -Fq 'mysqladmin ping -h127.0.0.1 -P3308' "$tmp/calls"
grep -Fq 'DROP DATABASE IF EXISTS `custom_unit`' "$tmp/calls"
grep -Fq 'DROP DATABASE IF EXISTS `custom_empty`' "$tmp/calls"
grep -Fq 'php bin/console --env=test doctrine:schema:drop --full-database --force' "$tmp/calls"
grep -Fq 'php bin/console --env=test doctrine:schema:create' "$tmp/calls"
if grep -Fq -- '--env=test_empty' "$tmp/calls"; then
    echo 'Expected the test_empty database to stay empty.' >&2
    exit 1
fi
[[ "$(grep -Fc 'env 127.0.0.1 3308 custom_unit custom_empty' "$tmp/calls")" -eq 2 ]]
grep -Fq 'mysql -h127.0.0.1 -P3308 -uroot -proot custom_unit' "$tmp/calls"

if grep -Fq 'custom_unit1' "$tmp/calls"; then
    echo 'Expected no databases for ParaTest with TEST_PROCESSES=0.' >&2
    exit 1
fi

run_setup TEST_PROCESSES=2 DB_UNITTEST_NAME=custom_unit DB_TEST_EMPTY_NAME=custom_empty
for token in '' 1 2; do
    grep -Fq "CREATE DATABASE \`custom_unit${token}\`" "$tmp/calls"
    grep -Fq "CREATE DATABASE \`custom_empty${token}\`" "$tmp/calls"
    grep -Fq "GRANT ALL PRIVILEGES ON \`custom_unit${token}\`.* TO 'runalyze_test'@'%'" "$tmp/calls"
    grep -Fq "GRANT ALL PRIVILEGES ON \`custom_empty${token}\`.* TO 'runalyze_test'@'%'" "$tmp/calls"
    [[ "$(grep -Fc "token '${token}'" "$tmp/calls")" -eq 2 ]]
done

run_setup
for token in '' 1 2 3; do
    grep -Fq "CREATE DATABASE \`runalyze_unittest${token}\`" "$tmp/calls"
done
if grep -Fq 'runalyze_unittest4' "$tmp/calls"; then
    echo 'Expected databases for one ParaTest process per processor.' >&2
    exit 1
fi

run_setup DB_TEST_USER=custom_user
grep -Fq "TO 'custom_user'@'%'" "$tmp/calls"

run_setup DB_TEST_USER=root
if grep -Fq 'GRANT' "$tmp/calls"; then
    echo 'Expected no privileges to be granted to the root user.' >&2
    exit 1
fi

echo 'Test database setup regression tests passed.'
