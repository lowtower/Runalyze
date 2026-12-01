#!/usr/bin/env bash
set -euo pipefail

target="${1:?Specify app, worker, worker-poster or worker-garmin}"
case "$target" in
    app|worker|worker-poster|worker-garmin) ;;
    *) echo "Unsupported image target: $target" >&2; exit 1 ;;
esac

image="runalyze-ci-$target:prod"
# These are test fixtures, not deployment credentials.
runtime_env=(
    -e APP_ENV=prod
    -e APP_DEBUG=0
    -e APP_SECRET=fixture-secret-not-for-real-use-0123456789
    -e DATABASE_PASSWORD=fixture-database-password
    -e MAILER_DSN=null://null
    -e UPDATE_DISABLED=yes
    -e MAIL_LOCALDOMAIN=https://runalyze.example.invalid
)
run_image() {
    docker run --rm --network none "${runtime_env[@]}" "$@"
}

expect_rejection() {
    local expected="$1"
    shift
    local output status=0
    output="$(run_image "$@" "$image" true 2>&1)" || status=$?
    if [[ "$status" != 1 ]] || ! grep -Fq "$expected" <<< "$output"; then
        printf 'Expected startup rejection (%s), got status %s:\n%s\n' "$expected" "$status" "$output" >&2
        exit 1
    fi
}

docker build --build-arg APP_ENV=prod --target "$target" -t "$image" .

expect_rejection 'APP_ENV does not match' -e APP_ENV=dev
expect_rejection 'APP_DEBUG=0' -e APP_DEBUG=1
expect_rejection 'APP_SECRET' -e APP_SECRET=
expect_rejection 'DATABASE_PASSWORD' -e DATABASE_PASSWORD=runalyze
expect_rejection 'DATABASE_PASSWORD' -e DATABASE_PASSWORD=short
expect_rejection 'UPDATE_DISABLED=yes' -e UPDATE_DISABLED=no
expect_rejection 'MAIL_LOCALDOMAIN' -e MAIL_LOCALDOMAIN=http://runalyze.example.invalid
expect_rejection "Runtime directory 'var" --tmpfs /var/www/html/var

# The Apache supervisor starts as root; check filesystem access as its
# request user. Worker commands must already run as the unprivileged user.
command=(bash -euc '
    [[ "$(id -u)" == "$(id -u www-data)" ]]
    [[ "$(cat /usr/local/etc/runalyze-build-env)" == prod ]]
    for tool in composer git install-php-extensions; do
        if command -v "$tool" >/dev/null; then
            echo "Unexpected production tool: $tool" >&2
            exit 1
        fi
    done
    [[ -z "$(find vendor -name .git -print -quit)" ]]
    [[ ! -e vendor/bin/phpunit && ! -d vendor/symfony/web-profiler-bundle ]]
    for path in . public public/index.php src inc config vendor vendor/autoload.php; do
        [[ ! -w "$path" ]]
    done
    for path in data/sessions var/cache public/uploads; do
        touch "$path/image-test"
        rm "$path/image-test"
    done
    [[ -s data/timezone.sqlite && -r data/timezone.sqlite ]]
    [[ -s data/email/disposable-domains.txt && -r data/email/disposable-domains.txt ]]
    php -r '\''
        require "vendor/autoload.php";
        foreach (["display_errors", "display_startup_errors", "expose_php"] as $setting) {
            if ((bool) ini_get($setting)) {
                throw new RuntimeException("Unexpected PHP setting: ".$setting);
            }
        }
        if (!ini_get("log_errors") || !extension_loaded("Zend OPcache") || ini_get("opcache.validate_timestamps") !== "0") {
            throw new RuntimeException("Unexpected production logging or OPcache configuration");
        }
        if (extension_loaded("xdebug") || extension_loaded("ast") || class_exists("PHPUnit\\Framework\\TestCase")) {
            throw new RuntimeException("Unexpected development dependency");
        }
    '\''
')
# Boot the real production kernel; an autoloader check alone does not detect
# bundles or services missing from the no-dev dependency set.
restricted=(
    --read-only --cap-drop ALL --security-opt no-new-privileges:true
    --tmpfs /tmp:rw,nosuid,nodev,mode=1777
    --mount type=volume,target=/var/www/html/data
    --mount type=volume,target=/var/www/html/var
    --mount type=volume,target=/var/www/html/public/uploads
    --user www-data -e ENTRYPOINT_ROLE=worker
)
run_image "${restricted[@]}" "$image" php bin/console --env=prod --no-interaction about
run_image "${restricted[@]}" "$image" bash -euc '
    grep -Eq "^CapEff:[[:space:]]+0+$" /proc/self/status
    grep -Eq "^NoNewPrivs:[[:space:]]+1$" /proc/self/status
    awk '\''$5 == "/" && $6 ~ /^ro(,|$)/ { found = 1 } END { exit !found }'\'' /proc/self/mountinfo
    touch /tmp/runtime-check
    rm /tmp/runtime-check
'

if [[ "$target" == app ]]; then
    run_image "$image" setpriv --reuid=www-data --regid=www-data --init-groups --no-new-privs -- "${command[@]}"
    run_image --security-opt no-new-privileges:true "$image" apache2ctl configtest
    bash tests/shell/production-volume-test.sh "$image"
    bash tests/shell/production-database-test.sh "$image"
else
    run_image "$image" "${command[@]}"
    run_image "$image" bash -euc 'grep -Eq "^NoNewPrivs:[[:space:]]+1$" /proc/self/status'
fi

case "$target" in
    worker-poster)
        run_image "$image" /opt/venv/bin/python3 -c 'import gpxtrackposter'
        run_image "$image" rsvg-convert --version
        ;;
    worker-garmin)
        run_image "$image" /opt/venv/bin/python3 -c 'import garminconnect'
        ;;
esac

echo "Production image checks passed: $target"
