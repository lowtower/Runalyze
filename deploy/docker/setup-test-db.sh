#!/usr/bin/env bash
#
# Prepares the databases of the tests ("composer test:setup"):
#  - the MySQL database for the legacy tests
#  - the empty MySQL database for the test_empty environment
#  - the schema of the SQLite database of the kernel tests
#
# Each ParaTest process ("composer test:parallel") gets its own databases. ParaTest starts one process
# for each processor. Set TEST_PROCESSES to prepare databases for another number of processes.
#
# The test database lives in RAM (service "db-test"), so run this again after it was restarted.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."

export DB_TEST_HOST="${DB_TEST_HOST:-db-test}"
export DB_TEST_PORT="${DB_TEST_PORT:-3306}"
DB_ROOT_USER="${DB_ROOT_USER:-root}"
DB_ROOT_PASSWORD="${DB_ROOT_PASSWORD:-root}"
export DB_UNITTEST_NAME="${DB_UNITTEST_NAME:-runalyze_unittest}"
export DB_TEST_EMPTY_NAME="${DB_TEST_EMPTY_NAME:-runalyze_test_empty}"
DB_TEST_USER="${DB_TEST_USER:-runalyze_test}"
DB_WAIT_TIMEOUT="${DB_WAIT_TIMEOUT:-60}"
TEST_PROCESSES="${TEST_PROCESSES:-$(nproc)}"

log() {
    echo "[test-setup] $*"
}

if [[ "${DB_TEST_HOST}" == "db" ]]; then
    log "ERROR: Refusing to recreate test databases on the development database service." >&2
    exit 1
fi

if [[ ! "${DB_UNITTEST_NAME}" =~ ^[a-zA-Z0-9_]+$ || ! "${DB_TEST_EMPTY_NAME}" =~ ^[a-zA-Z0-9_]+$ ]]; then
    log "ERROR: Test database names must contain only letters, digits and underscores." >&2
    exit 1
fi

if [[ "${DB_UNITTEST_NAME}" == "${DB_TEST_EMPTY_NAME}" ||
      "${DB_UNITTEST_NAME}" == "${DATABASE_NAME:-runalyze}" ||
      "${DB_TEST_EMPTY_NAME}" == "${DATABASE_NAME:-runalyze}" ]]; then
    log "ERROR: Test database names must be distinct from each other and the application database." >&2
    exit 1
fi

mysql_args=(-h"${DB_TEST_HOST}" -P"${DB_TEST_PORT}" -u"${DB_ROOT_USER}" -p"${DB_ROOT_PASSWORD}")

log "Waiting for MySQL at ${DB_TEST_HOST}:${DB_TEST_PORT} ..."

waited=0
until mysqladmin ping "${mysql_args[@]}" --silent > /dev/null; do
    if [ "${waited}" -ge "${DB_WAIT_TIMEOUT}" ]; then
        log "ERROR: MySQL at ${DB_TEST_HOST}:${DB_TEST_PORT} did not answer within ${DB_WAIT_TIMEOUT}s." >&2
        exit 1
    fi

    sleep 2
    waited=$((waited + 2))
done

log "MySQL is ready."

log "Clearing the caches of the test environments ..."
rm -rf var/cache/test var/cache/test_empty \
    || log "WARNING: could not remove var/cache/test and var/cache/test_empty completely." >&2

create_databases() {
    # ParaTest sets TEST_TOKEN in each process, the application adds it to the names of the databases.
    local token="$1" unittest_name="${DB_UNITTEST_NAME}$1" empty_name="${DB_TEST_EMPTY_NAME}$1"

    log "Recreating the databases ${unittest_name} and ${empty_name} ..."
    mysql "${mysql_args[@]}" -e "
        DROP DATABASE IF EXISTS \`${unittest_name}\`;
        DROP DATABASE IF EXISTS \`${empty_name}\`;
        CREATE DATABASE \`${unittest_name}\`;
        CREATE DATABASE \`${empty_name}\`;
    "

    # The root user has access to all databases already.
    if [[ "${DB_TEST_USER}" != "${DB_ROOT_USER}" ]]; then
        mysql "${mysql_args[@]}" -e "
            GRANT ALL PRIVILEGES ON \`${unittest_name}\`.* TO '${DB_TEST_USER}'@'%';
            GRANT ALL PRIVILEGES ON \`${empty_name}\`.* TO '${DB_TEST_USER}'@'%';
        "
    fi

    log "Recreating the SQLite database (environment test) ..."
    TEST_TOKEN="${token}" php bin/console --env=test doctrine:schema:drop --full-database --force
    TEST_TOKEN="${token}" php bin/console --env=test doctrine:schema:create

    log "Importing the legacy schema into ${unittest_name} ..."
    mysql "${mysql_args[@]}" "${unittest_name}" < migrations/structure.sql
}

create_databases ''

for ((process = 1; process <= TEST_PROCESSES; process++)); do
    create_databases "${process}"
done

log "Done."
