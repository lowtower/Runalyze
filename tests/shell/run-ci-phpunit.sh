#!/usr/bin/env bash
set -euo pipefail

if [[ $# != 2 ]]; then
    echo "Usage: $0 IMAGE CHECKOUT_DIRECTORY" >&2
    exit 2
fi

image="$1"
checkout="$(cd "$2" && pwd)"

# GitHub Actions service containers expose MariaDB and Redis on the runner.
# Keep the schema setup and PHPUnit in one container so they share /dev/shm.
docker run --rm --network host --shm-size=512m \
    --user "$(id -u):$(id -g)" \
    --env HOME=/tmp --env COMPOSER_HOME=/tmp/composer \
    --env TZ --env TEST_TIMEZONE --env DATABASE_PREFIX \
    --env DB_TEST_HOST --env DB_TEST_PORT --env DB_TEST_USER --env DB_TEST_PASSWORD \
    --env DB_UNITTEST_NAME --env DB_TEST_EMPTY_NAME \
    --env TEST_SQLITE_PATH --env REDIS_URL --env MAILER_DSN \
    --mount "type=bind,source=$checkout,target=/var/www/html" \
    --workdir /var/www/html --entrypoint bash "$image" -euo pipefail -c '
        # The development image sets APP_ENV=dev; use the checked-out Dotenv
        # configuration, as on the previous host-based CI runner.
        unset APP_ENV
        export XDEBUG_MODE=off
        # Do not reuse the root-owned Composer cache from the image build.
        export COMPOSER_HOME="$(mktemp -d /tmp/composer-home.XXXXXX)"
        export COMPOSER_CACHE_DIR="$COMPOSER_HOME/cache"
        mkdir -p "$COMPOSER_CACHE_DIR"
        SQLITE_MOD_SPATIALITE="$(dpkg -L libsqlite3-mod-spatialite | grep -m1 "/mod_spatialite.so$")"
        export SQLITE_MOD_SPATIALITE
        test -f "$SQLITE_MOD_SPATIALITE"
        php -v
        composer install --no-interaction --prefer-dist --no-progress --no-scripts
        composer download:timezone-database
        composer download:disposable-domains-list
        composer download:tif-testfiles || true
        composer test:setup
        mkdir -p var/log var/coverage
        if [[ -f tests/Performance/overpass.py ]]; then
            python3 tests/Performance/overpass.py
            RUNALYZE_MEASURE=1 php vendor/bin/phpunit -c phpunit.xml.dist --no-coverage --no-logging \
                --filter testPersistedImportAndBatchedRecalculation tests/CoreBundle/Controller/ExternalRestApi/ImportActivityControllerTest.php
        fi
        composer test:coverage-clover -- --display-all
        # Older baseline revisions may not contain the performance benchmark.
        if [[ -f tests/Performance/measure.php ]]; then
            XDEBUG_MODE=off php tests/Performance/measure.php
        fi
    '
