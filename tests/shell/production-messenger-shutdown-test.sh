#!/usr/bin/env bash
set -euo pipefail

project="${1:?Specify the disposable Compose project}"
fixture="${2:?Specify its synthetic environment file}"
tag="${3:?Specify its local image tag}"
[[ "$project" =~ ^runalyze-startup-ci-[0-9]+-[a-z0-9]+$ && "$project" == "$tag" ]]
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
temporary="$(mktemp -d)"
image="runalyze-worker:$tag-inflight"
consumer="$project-inflight"
compose=(docker compose --project-name "$project" --env-file "$fixture" -f "$root/docker-compose.prod.yaml" --profile garmin)
cleanup() {
    local status=$?
    if [[ "$status" != 0 ]]; then
        docker logs "$consumer" >&2 || true
        docker inspect --format '{{json .State}}' "$consumer" >&2 || true
    fi
    docker rm -f "$consumer" >/dev/null 2>&1 || true
    docker image rm "$image" >/dev/null 2>&1 || true
    rm -rf "$temporary"
}
trap cleanup EXIT

# Register a test-only message and handler in a derived worker image.
# No production service or handler is modified.
cat > "$temporary/ShutdownFixtureMessage.php" <<'PHP'
<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Message;

final readonly class ShutdownFixtureMessage
{
    public function __construct(public string $id) {}
}
PHP
cat > "$temporary/ShutdownFixtureHandler.php" <<'PHP'
<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\MessageHandler;

use Runalyze\Bundle\CoreBundle\Message\ShutdownFixtureMessage;
use RuntimeException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ShutdownFixtureHandler
{
    public function __invoke(ShutdownFixtureMessage $message): void
    {
        $directory = '/var/www/html/var/shutdown-ci';
        if (file_put_contents($directory . '/' . $message->id . '.started', 'started') === false) {
            throw new RuntimeException('Cannot record fixture start.');
        }

        $deadline = hrtime(true) + 60_000_000_000;
        while (!is_file($directory . '/' . $message->id . '.release')) {
            if (hrtime(true) >= $deadline) {
                throw new RuntimeException('Timed out waiting for fixture release.');
            }
            usleep(100_000);
            clearstatcache();
        }

        if (file_put_contents($directory . '/' . $message->id . '.completed', 'completed') === false) {
            throw new RuntimeException('Cannot record fixture completion.');
        }
    }
}
PHP
cat > "$temporary/shutdown_fixture.php" <<'PHP'
<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Message\ShutdownFixtureMessage;
use Runalyze\Bundle\CoreBundle\MessageHandler\ShutdownFixtureHandler;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $configurator): void {
    $configurator->services()->set(ShutdownFixtureHandler::class)->autoconfigure();
    $configurator->extension('framework', [
        'messenger' => [
            'transports' => [
                'shutdown_fixture' => 'doctrine://default?queue_name=shutdown_fixture&auto_setup=0',
            ],
            'routing' => [
                ShutdownFixtureMessage::class => 'shutdown_fixture',
            ],
        ],
    ]);
};
PHP
printf 'FROM runalyze-worker:%s\nCOPY ShutdownFixtureMessage.php /var/www/html/src/CoreBundle/Message/\nCOPY ShutdownFixtureHandler.php /var/www/html/src/CoreBundle/MessageHandler/\nCOPY shutdown_fixture.php /var/www/html/config/packages/\n' "$tag" > "$temporary/Dockerfile"
docker build --network none --pull=false -t "$image" "$temporary"

# Reuse the production worker configuration, network and named volumes.
# Isolate the fixture queue from the real backup/poster/Garmin consumers.
fixture_compose=(docker compose --project-name "$project" --env-file "$fixture" -f "$root/docker-compose.prod.yaml")
run_fixture() {
    PROD_BACKUP_IMAGE="$image" "${fixture_compose[@]}" run --rm --no-deps --pull never -T worker-backup "$@"
}
# The existing worker cache may contain the normal production container.
# Clear it only after the actual backup worker is stopped.
"${compose[@]}" stop -t 60 worker-backup
run_fixture bash -euc 'rm -rf var/cache/prod; mkdir -p var/shutdown-ci'
run_fixture php <<'PHP'
<?php

require 'vendor/autoload.php';

use Runalyze\Bundle\CoreBundle\Message\ShutdownFixtureMessage;

new Symfony\Component\Dotenv\Dotenv()->bootEnv('.env');
$kernel = new App\Kernel('prod', false);
$kernel->boot();
$bus = $kernel->getContainer()->get('messenger.default_bus');
$bus->dispatch(new ShutdownFixtureMessage('first'));
$bus->dispatch(new ShutdownFixtureMessage('second'));
$kernel->shutdown();
PHP

query() {
    "${compose[@]}" exec -T db bash -euc 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb --batch --skip-column-names --user="$MARIADB_USER" --database="$MARIADB_DATABASE" --execute="$1"' _ "$1"
}
[[ "$(query "SELECT COUNT(*) FROM messenger_messages WHERE queue_name='shutdown_fixture'")" == 2 ]]
PROD_BACKUP_IMAGE="$image" "${fixture_compose[@]}" run -d --no-deps --pull never --name "$consumer" worker-backup php bin/console messenger:consume shutdown_fixture --time-limit=120 --no-interaction -vv
for ((attempt=0; attempt<100; attempt++)); do
    if docker exec "$consumer" test -f var/shutdown-ci/first.started; then break; fi
    sleep 0.2
done
docker exec "$consumer" test -f var/shutdown-ci/first.started
docker exec "$consumer" test ! -f var/shutdown-ci/first.completed
docker exec "$consumer" test ! -f var/shutdown-ci/second.started
# Deliver SIGTERM without allowing the engine to escalate to SIGKILL.
docker kill --signal TERM "$consumer" >/dev/null
# Confirm the worker handles the signal while the first handler is blocked.
for ((attempt=0; attempt<100; attempt++)); do
    if docker logs "$consumer" 2>&1 | grep -Ei 'Received signal|Stopping worker|stop signal|signal received' >/dev/null; then break; fi
    sleep 0.2
done
docker logs "$consumer" 2>&1 | grep -Ei 'Received signal|Stopping worker|stop signal|signal received'
[[ "$(docker inspect --format '{{.State.Running}}' "$consumer")" == true ]]
docker exec "$consumer" touch var/shutdown-ci/first.release
[[ "$(timeout 30 docker wait "$consumer")" == 0 ]]
[[ "$(docker inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$consumer")" == 'exited 0' ]]
# Use an independent container to inspect persisted handler markers and
# the actual Doctrine acknowledgement state after the consumer exits.
run_fixture bash -euc '
    test -f var/shutdown-ci/first.completed
    test ! -f var/shutdown-ci/second.started
    test ! -f var/shutdown-ci/second.completed
'
[[ "$(query "SELECT COUNT(*) FROM messenger_messages WHERE queue_name='shutdown_fixture'")" == 1 ]]
[[ "$(query "SELECT COUNT(*) FROM messenger_messages WHERE queue_name='shutdown_fixture' AND delivered_at IS NULL")" == 1 ]]
[[ "$(query "SELECT COUNT(*) FROM messenger_messages WHERE queue_name='failed'")" == 0 ]]
# Remove only the test queue and markers, then return the normal worker
# to the original production image and regenerate its production cache.
query "DELETE FROM messenger_messages WHERE queue_name='shutdown_fixture'" >/dev/null
run_fixture bash -euc 'rm -rf var/shutdown-ci var/cache/prod'
docker rm "$consumer" >/dev/null
# Do not rerun dependency gates against the already running project.
"${compose[@]}" up -d --no-deps --no-recreate --no-build --pull never worker-backup
worker_id="$("${compose[@]}" ps -q worker-backup)"
[[ "$worker_id" =~ ^[0-9a-f]{12,64}$ ]]
# Docker reports running before Symfony has registered its signal handlers.
# Wait for the actual PID 1 to catch SIGTERM, rather than using a fixed sleep.
worker_ready() {
    docker exec "$worker_id" php -r '
        $status = file_get_contents("/proc/1/status");
        if (!preg_match("/^SigCgt:\\s+([0-9a-f]+)$/mi", $status, $matches)) {
            exit(1);
        }
        // SIGTERM is signal 15, represented by bit 14.
        exit((hexdec(substr($matches[1], -4)) & 0x4000) !== 0 ? 0 : 1);
    '
}
for ((attempt=0; attempt<100; attempt++)); do
    if worker_ready; then break; fi
    sleep 0.2
done
worker_ready
echo 'Regular backup worker is ready to handle SIGTERM.'
echo 'In-flight Messenger SIGTERM, completion, acknowledgement and pending-message checks passed.'
