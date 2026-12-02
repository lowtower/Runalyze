#!/usr/bin/env bash
set -euo pipefail

image="${1:?Usage: coverage-runtime-fingerprint.sh IMAGE MARIADB_CONTAINER REDIS_CONTAINER}"
temporary="$(mktemp -d)"
trap 'rm -rf "$temporary"' EXIT

# Keep the coverage-relevant runtime contract, without hashing unrelated
# workflow jobs, OS package updates, build timestamps or runner kernels.
docker run --rm --network none --entrypoint bash "$image" -euo pipefail -c '
    export XDEBUG_MODE=coverage LC_ALL=C
    uname -m
    . /etc/os-release
    printf "os=%s:%s\n" "$ID" "$VERSION_ID"
    php -r '"'"'
        echo "php=", PHP_VERSION, PHP_EOL;
        echo "int_size=", PHP_INT_SIZE, PHP_EOL;
        echo "zts=", PHP_ZTS, PHP_EOL;
        echo "debug=", PHP_DEBUG, PHP_EOL;
        foreach (get_loaded_extensions() as $name) {
            echo $name, "=", phpversion($name), PHP_EOL;
        }
    '"'"' | sort
    dpkg-query -W -f="\${Package} \${Version}\\n" |
        grep -E "^(libsqlite3-|libspatialite|spatialite-bin |sqlite3 |libicu|libxml2|libmariadb|mariadb-client|tzdata )" |
        sort
    find /usr/local/etc/php -type f -print0 | sort -z | xargs -0 sha256sum
    composer --version 2>/dev/null | sed -E "s/^(Composer version [^ ]+).*/\1/"
' > "$temporary/php-runtime"

# Service versions matter for integration-test execution. Keep exact service
# image identities, but avoid the unrelated host kernel and image build ID.
mariadb_container="${2:?Specify the MariaDB service container ID}"
redis_container="${3:?Specify the Redis service container ID}"
for service in mariadb redis; do
    case "$service" in
        mariadb) container="$mariadb_container" ;;
        redis) container="$redis_container" ;;
    esac
    [[ "$container" =~ ^[0-9a-f]{64}$ ]] || { echo "Invalid $service container ID." >&2; exit 1; }
    identity="$(docker inspect --type container --format '{{.Image}}' "$container")"
    [[ "$identity" =~ ^sha256:[0-9a-f]{64}$ ]] || { echo "Invalid $service image ID." >&2; exit 1; }
    printf '%s %s\n' "$service" "$identity"
done > "$temporary/services"

{
    sha256sum tests/shell/run-ci-phpunit.sh "$0"
    # Include the PHPUnit job (service configuration, environment and steps),
    # rather than unrelated QA, image build or publishing jobs.
    awk '/^  tests:$/ { active=1 } active && /^  [a-zA-Z0-9_-]+:$/ && !/^  tests:$/ { exit } active { print }' .github/workflows/ci.yml | sha256sum
} > "$temporary/test-contract"

# Diagnostics go to stderr; stdout remains exactly one fingerprint.
for component in php-runtime services test-contract; do
    printf 'Coverage component %s: %s\n' "$component" "$(sha256sum "$temporary/$component" | cut -d ' ' -f1)" >&2
    cat "$temporary/$component" >&2
done

(
    cd "$temporary"
    sha256sum php-runtime services test-contract
) | sha256sum | cut -d ' ' -f1
