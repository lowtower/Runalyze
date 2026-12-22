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

case "${2:-build}" in
    build) docker build --build-arg APP_ENV=prod --target "$target" -t "$image" . ;;
    --no-build) docker image inspect "$image" >/dev/null ;;
    *) echo 'Expected build or --no-build.' >&2; exit 2 ;;
esac

expect_rejection 'APP_ENV does not match' -e APP_ENV=dev
expect_rejection 'APP_DEBUG=0' -e APP_DEBUG=1
expect_rejection 'APP_SECRET' -e APP_SECRET=
expect_rejection 'DATABASE_PASSWORD' -e DATABASE_PASSWORD=runalyze
expect_rejection 'DATABASE_PASSWORD' -e DATABASE_PASSWORD=short
expect_rejection 'UPDATE_DISABLED=yes' -e UPDATE_DISABLED=no
for origin in http://runalyze.example.invalid http://localhost.example.invalid http://127.0.0.1:8080 http://localhost/path; do
    expect_rejection 'MAIL_LOCALDOMAIN' -e "MAIL_LOCALDOMAIN=$origin"
done
run_image -e MAIL_LOCALDOMAIN=http://localhost:8080 "$image" true
expect_rejection 'either APP_SECRET or APP_SECRET_FILE' -e APP_SECRET_FILE=/dev/null
expect_rejection 'Cannot read the file given in APP_SECRET_FILE' -e APP_SECRET= -e APP_SECRET_FILE=/missing
for proxy in REMOTE_ADDR private_ranges 0.0.0.0 :: 192.0.2.0/24 invalid --help '192.0.2.10,'; do
    expect_rejection 'SYMFONY_TRUSTED_PROXIES' -e "SYMFONY_TRUSTED_PROXIES=$proxy"
done
expect_rejection "Runtime directory 'var" --tmpfs /var/www/html/var

# The Apache supervisor starts as root; check filesystem access as its
# request user. Worker commands must already run as the unprivileged user.
command=(bash -euc '
    [[ "$(id -u)" == "$(id -u www-data)" ]]
    [[ "$(cat /usr/local/etc/runalyze-build-env)" == prod ]]
    for tool in node npm npx composer git install-php-extensions gcc g++ make autoconf dpkg-buildpackage re2c; do
        if command -v "$tool" >/dev/null; then
            echo "Unexpected production tool: $tool" >&2
            exit 1
        fi
    done
    for package in linux-libc-dev libc6-dev libc-dev-bin gcc g++ autoconf dpkg-dev libdpkg-perl liberror-perl make re2c mount; do
        if dpkg-query -W -f="\${db:Status-Status}" "$package" 2>/dev/null | grep -qx installed; then
            echo "Unexpected production build package: $package" >&2
            exit 1
        fi
    done
    dpkg --compare-versions "$(dpkg-query -W -f="\${Version}" libzstd1)" ge "1.5.7+dfsg-1+deb13u1"
    [[ -z "$(find vendor -name .git -print -quit)" ]]
    [[ ! -e vendor/bin/phpunit && ! -d vendor/symfony/web-profiler-bundle ]]
    for path in . public public/index.php src inc config vendor vendor/autoload.php; do
        [[ ! -w "$path" ]]
    done
    [[ ! -e public/uploads ]]
    # Check the copied source tree before exercising runtime behavior.
    for path in .env composer.json composer.lock symfony.lock templates/dashboard/base.html.twig \
        inc/install/structure.sql src/Kernel.php bin/console \
        call/perl/fittorunalyze.pl call/perl/ttbincnv \
        config/bundles.php config/services.php config/routes.php \
        docker/initialize-production-volumes.sh docker/initialize-secrets.sh docker/prepare-production-database.sh \
        docker/runalyze-entrypoint-common.sh public/index.php; do
        [[ -f "$path" && -r "$path" ]] || { echo "Missing required runtime file: $path" >&2; exit 1; }
    done
    for path in plugins lib migrations templates translations; do
        [[ -d "$path" && -r "$path" ]] || { echo "Missing runtime directory: $path" >&2; exit 1; }
    done
    for path in .git .github .gitea .env.dev .env.test .env.test_empty .env.dist \
        .env.compose.prod.example .env.local .env.local.php .env.prod.local \
        auth.json Dockerfile docker-compose.yml docker-compose.prod.yaml \
        docker-compose.override.yaml tests phpunit.xml.dist phpunit-baseline.xml \
        phpstan.dist.neon rector.php ecs.php assets scripts docs node_modules \
        package.json package-lock.json vite.config.ts vite.config.mts .npmrc bin/deploy_rsa.enc bin/travis_build.sh \
        bin/download-tif-testfiles.sh docker/setup-test-db.sh docker/mysql \
        config/services_test.php config/services_test_empty.php \
        config/packages/debug.php config/packages/liip_test_fixtures.php \
        config/packages/web_profiler.php config/routes/web_profiler.php; do
        [[ ! -e "$path" && ! -L "$path" ]] || { echo "Unexpected production file: $path" >&2; exit 1; }
    done
    for path in data/sessions var/cache; do
        touch "$path/image-test"
        rm "$path/image-test"
    done
    for path in public/build/entrypoints.json public/build/manifest.json \
        public/build/third-party-licenses.json public/build/third-party-notices.json; do
        [[ -s "$path" && -r "$path" && ! -w "$path" ]]
    done
    for path in public/assets/js/scripts.min.js public/assets/js/scripts.min.js.map \
        public/assets/css/runalyze-installer.css public/assets/css/runalyze-style.css; do
        [[ ! -e "$path" && ! -L "$path" ]]
    done
    php -r '\''
        $entries = json_decode(file_get_contents("public/build/entrypoints.json"), true, flags: JSON_THROW_ON_ERROR);
        $manifest = json_decode(file_get_contents("public/build/manifest.json"), true, flags: JSON_THROW_ON_ERROR);
        $names = array_keys($entries["entryPoints"] ?? []);
        sort($names);
        if ($names !== ["application", "installer", "runtime-full"]) {
            throw new RuntimeException("Unexpected production frontend entrypoints");
        }
        $app = $entries["entryPoints"]["runtime-full"] ?? [];
        $scripts = $app["js"] ?? [];
        $dynamic = $app["dynamic"] ?? [];
        $preload = $app["preload"] ?? [];
        $styles = $app["css"] ?? [];
        if (($entries["isProd"] ?? false) !== true || ($entries["devServer"] ?? null) !== null || !$scripts || !$manifest) {
            throw new RuntimeException("Invalid production frontend manifests");
        }
        foreach (["installer", "application"] as $name) {
            $entry = $entries["entryPoints"][$name] ?? [];
            $entryStyles = $entry["css"] ?? [];
            if (($entry["js"] ?? null) !== [] || count($entryStyles) !== 1 || !str_ends_with($entryStyles[0], ".css")) {
                throw new RuntimeException("Invalid production CSS entry: ".$name);
            }
            $styles = array_merge($styles, $entryStyles);
        }
        $lazy = [];
        foreach (["renderer", "climb-score-view", "race-performance-chart-view", "d3-plot"] as $name) {
            $matches = glob("public/build/".$name."-*.js");
            if (count($matches) !== 1) {
                throw new RuntimeException("Missing or duplicate lazy chart chunk: ".$name);
            }
            $lazy[] = substr($matches[0], strlen("public/"));
        }
        if (array_intersect($lazy, array_map(fn ($path) => ltrim($path, "/"), array_merge($scripts, $preload)))) {
            throw new RuntimeException("Lazy chart chunks must not be eager entrypoint assets");
        }
        foreach (array_merge($scripts, $dynamic, $preload, $styles, $lazy, array_values($manifest)) as $path) {
            $file = "public/".ltrim($path, "/");
            if (!str_starts_with($file, "public/build/") || !is_file($file) || filesize($file) === 0 || !is_readable($file) || is_writable($file)) {
                throw new RuntimeException("Invalid production frontend asset: ".$path);
            }
        }
    '\''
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
    # Exercise Symfony's actual production request handling with no network
    # access. Simulate both a trusted proxy and a direct, untrusted client.
    run_image "${restricted[@]}" -e SYMFONY_TRUSTED_PROXIES=192.0.2.10,2001:db8::10 \
        -e SYMFONY_TRUSTED_HOSTS='.*' -e SYMFONY_TRUSTED_HEADERS=x-forwarded-host \
        "$image" php -r '
        require "vendor/autoload.php";
        new Symfony\Component\Dotenv\Dotenv()->bootEnv(".env");
        $kernel = new App\Kernel("prod", false);
        $kernel->boot();

        $headers = [
            "HTTP_X_FORWARDED_PROTO" => "https",
            "HTTP_X_FORWARDED_HOST" => "untrusted.example.invalid",
            "HTTP_X_FORWARDED_PORT" => "443",
            "HTTP_X_FORWARDED_FOR" => "198.51.100.10",
        ];
        foreach (["192.0.2.10", "2001:db8::10"] as $proxy) {
            $request = Symfony\Component\HttpFoundation\Request::create(
                "http://runalyze.example.invalid/", server: $headers + ["REMOTE_ADDR" => $proxy]
            );
            if (!$request->isSecure() || $request->getHost() !== "runalyze.example.invalid" || $request->getPort() !== 443 || $request->getClientIp() !== "198.51.100.10") {
                throw new RuntimeException("Trusted proxy configuration is incorrect");
            }
        }
        $direct = Symfony\Component\HttpFoundation\Request::create(
            "http://runalyze.example.invalid/", server: $headers + ["REMOTE_ADDR" => "192.0.2.20"]
        );
        if ($direct->isSecure() || $direct->getClientIp() !== "192.0.2.20") {
            throw new RuntimeException("Untrusted forwarding headers were accepted");
        }

        try {
            Symfony\Component\HttpFoundation\Request::create("http://runalyzeXexample.invalid/")->getHost();
            throw new RuntimeException("Unexpected host accepted");
        } catch (Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException $exception) {
        }

        $container = $kernel->getContainer();
        $context = $container->get("router")->getContext();
        if ($context->getHost() !== "runalyze.example.invalid" || $context->getScheme() !== "https") {
            throw new RuntimeException("Unexpected CLI router context");
        }
        $options = $container->getParameter("session.storage.options");
        if ($options["cookie_secure"] !== true || $options["cookie_httponly"] !== true) {
            throw new RuntimeException("Unexpected session cookie configuration");
        }
        $kernel->shutdown();
    '
    run_image "${restricted[@]}" -e SYMFONY_TRUSTED_PROXIES= "$image" php -r '
        require "vendor/autoload.php";
        new Symfony\Component\Dotenv\Dotenv()->bootEnv(".env");
        $kernel = new App\Kernel("prod", false);
        $kernel->boot();
        $request = Symfony\Component\HttpFoundation\Request::create(
            "http://runalyze.example.invalid/", server: ["REMOTE_ADDR" => "192.0.2.10", "HTTP_X_FORWARDED_PROTO" => "https"]
        );
        if ($request->isSecure()) {
            throw new RuntimeException("Forwarded headers trusted without an explicit proxy");
        }
        $kernel->shutdown();
    '
    run_image "${restricted[@]}" "$image" php bin/console --env=prod --no-interaction \
        debug:config security firewalls.default.remember_me --format=json | python3 -c '
import json
import sys

config = json.load(sys.stdin)
assert config["secure"] is True
assert config["httponly"] is True
assert config["samesite"] == "lax"
'
    echo 'Production proxy, router and cookie configuration checks passed.'
    bash tests/shell/production-volume-test.sh "$image"
    bash tests/shell/production-database-test.sh "$image"
    bash tests/shell/production-compose-startup-test.sh "$image"
else
    if run_image "$image" php /usr/local/bin/runalyze-worker-healthcheck.php; then
        echo "A non-consumer process must not be reported healthy." >&2
        exit 1
    fi
    run_image "$image" php -r 'if (!extension_loaded("pcntl") || !function_exists("pcntl_signal") || !function_exists("pcntl_async_signals")) { exit(1); }'
    run_image "$image" "${command[@]}"
    run_image "$image" bash -euc 'grep -Eq "^NoNewPrivs:[[:space:]]+1$" /proc/self/status'
fi

if [[ "$target" == worker-poster || "$target" == worker-garmin ]]; then
    run_image "$image" bash -euc '
        for package in python3-venv python3.13-venv python3-pip-whl python3-setuptools-whl; do
            if dpkg-query -W -f="\${db:Status-Status}" "$package" 2>/dev/null | grep -qx installed; then
                echo "Unexpected Python bootstrap package: $package" >&2
                exit 1
            fi
        done
    '
    run_image "$image" /opt/venv/bin/python3 -I -c '
import importlib.util
import pathlib
import ssl
import sys
import zlib

assert sys.prefix == "/opt/venv"
assert sys.prefix != sys.base_prefix
assert ssl.create_default_context().cert_store_stats()["x509_ca"] > 0
assert zlib.decompress(zlib.compress(b"runtime")) == b"runtime"
assert importlib.util.find_spec("pip") is None
assert not list(pathlib.Path("/opt/venv/bin").glob("pip*"))
'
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
