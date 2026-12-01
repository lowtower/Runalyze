#!/usr/bin/env bash
set -euo pipefail

image="${1:?Usage: coverage-runtime-fingerprint.sh IMAGE}"

# Hash the actual installed runtime, not the application image ID: source
# changes must not invalidate an otherwise compatible base coverage report.
{
    docker run --rm --network none --entrypoint bash "$image" -euo pipefail -c '
        export XDEBUG_MODE=coverage
        uname -m
        cat /etc/os-release
        php -v
        php -i | sed -E "/^(PHP Version|PHP API|Zend Extension|PHP Extension|Thread Safety|Debug Build|Configure Command) /!d"
        dpkg-query -W -f="\${Package} \${Version}\\n" | LC_ALL=C sort
        php -r '"'"'foreach (get_loaded_extensions() as $name) { echo $name, " ", phpversion($name), PHP_EOL; }'"'"' | LC_ALL=C sort
        find /usr/local/etc/php -type f -print0 | LC_ALL=C sort -z | xargs -0 sha256sum
        composer --version
    '
    # Include the runner kernel, test-service images and execution contract.
    uname -r
    for service in mariadb:12.3 redis:6.2-alpine; do
        docker image inspect --format '{{.Id}}' "$service"
    done
    sha256sum Dockerfile tests/shell/run-ci-phpunit.sh .github/workflows/ci.yml "$0"
} | sha256sum | cut -d ' ' -f1
