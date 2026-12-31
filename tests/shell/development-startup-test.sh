#!/usr/bin/env bash
set -euo pipefail

# Starts the development setup with the current checkout, so data/ and var/ get new owners.
cd "$(dirname "${BASH_SOURCE[0]}")/../.."

compose=(docker compose -f docker-compose.yml)
cleanup() {
    local status=$?
    if [[ "$status" != 0 ]]; then
        "${compose[@]}" ps -a >&2 || true
        "${compose[@]}" logs --no-color --tail=60 app worker db >&2 || true
    fi
    "${compose[@]}" down --volumes --remove-orphans >&2 || true
}
trap cleanup EXIT

if [[ -n "$("${compose[@]}" ps -a -q)" ]]; then
    trap - EXIT
    echo 'The development setup already exists. This test would delete its database.' >&2
    exit 1
fi

# Simulate a vendor volume seeded by an older image while keeping its autoloader.
"${compose[@]}" run --rm --no-deps -T --entrypoint sh app -s <<'STALE_VENDOR'
set -eu
php -r '$path = "vendor/composer/installed.json";
    $data = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $before = count($data["packages"]);
    $data["packages"] = array_values(array_filter($data["packages"], static fn ($package) => $package["name"] !== "symfony/ux-twig-component"));
    if (count($data["packages"]) !== $before - 1) exit(1);
    file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));'
rm -rf vendor/symfony/ux-twig-component
test -f vendor/autoload.php
php -r 'require "vendor/autoload.php"; exit(class_exists(Symfony\UX\TwigComponent\TwigComponentBundle::class) ? 1 : 0);'
STALE_VENDOR
"${compose[@]}" up -d --no-build app mailpit
for _ in {1..60}; do
    "${compose[@]}" exec -T app test -f var/.entrypoint-cache-ready && break
    sleep 2
done

"${compose[@]}" exec -T app php -r 'require "vendor/autoload.php"; exit(class_exists(Symfony\UX\TwigComponent\TwigComponentBundle::class) ? 0 : 1);'

console=("${compose[@]}" exec -T --user www-data app php bin/console --no-interaction)
"${console[@]}" runalyze:install --dry-run

export RUNALYZE_USERNAME=browser RUNALYZE_PASSWORD=browser-test-password
"${compose[@]}" exec -T --user www-data app sh -c 'cat > /tmp/password' <<< "$RUNALYZE_PASSWORD"
"${console[@]}" runalyze:install --username="$RUNALYZE_USERNAME" --email=browser@example.org --password-file=/tmp/password
"${compose[@]}" exec -T --user www-data app rm /tmp/password
"${console[@]}" runalyze:system:status

timeout 240 "${compose[@]}" up -d --no-build --wait --wait-timeout 180
curl --fail --silent --show-error --output /dev/null http://127.0.0.1:8080/en/login
curl --fail --silent --show-error --output /dev/null http://127.0.0.1:8025/readyz

sleep 10
worker="$("${compose[@]}" ps -q worker)"
[[ "$(docker inspect --format '{{.State.Running}} {{.RestartCount}}' "$worker")" == 'true 0' ]]
"${compose[@]}" exec -T worker sh -c 'tr "\0" " " < /proc/1/cmdline' | grep -Fq 'messenger:consume backup poster'

if [[ -n "${RUNALYZE_PLAYWRIGHT_IMAGE:-}" ]]; then
    # Keep application and Mailpit URLs unchanged.
    docker run --rm --init --ipc=host --network host \
        --user "$(id -u):$(id -g)" \
        --env HOME=/tmp \
        --env RUNALYZE_USERNAME \
        --env RUNALYZE_PASSWORD \
        --env RUNALYZE_URL \
        --env RUNALYZE_PLAYWRIGHT_BUNDLED_CHROMIUM=1 \
        --mount "type=bind,source=$PWD,target=/workspace" --workdir /workspace \
        "$RUNALYZE_PLAYWRIGHT_IMAGE" npx --no-install playwright test "$@"
else
    npx playwright test "$@"
fi

"${compose[@]}" exec -T app composer test:setup
"${compose[@]}" exec -T --user www-data app /opt/venv/bin/python3 - < tests/shell/poster-runtime-test.py

echo 'Development setup startup checks passed.'
