#!/usr/bin/env bash
set -euo pipefail

project="${1:?Specify the disposable Compose project}"
fixture="${2:?Specify its synthetic environment file}"
tag="${3:?Specify its local image tag}"
engine="${4:-docker}"
build_options=(--network none --pull=false)
case "$engine" in
    docker)
        [[ "$project" =~ ^runalyze-startup-ci-[0-9]+-[a-z0-9]+$ && "$project" == "$tag" ]]
        image_prefix=runalyze-
        ;;
    podman)
        [[ "$project" =~ ^runalyze-podman-ci-[0-9]+-[a-z0-9]+$ && "$tag" == prod ]]
        [[ "$(id -u)" != 0 && "$(podman info --format '{{.Host.Security.Rootless}}')" == true ]]
        image_prefix=localhost/runalyze-ci-
        build_options+=(--format docker)
        ;;
    *) exit 2 ;;
esac
worker_image="${image_prefix}worker-poster:$tag"
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
temporary="$(mktemp -d)"
image="${worker_image}-inflight"
consumer="$project-inflight"
compose=("$engine" compose --project-name "$project" --env-file "$fixture" -f "$root/docker-compose.prod.yaml" --profile garmin)
cleanup() {
    local status=$?
    if [[ "$status" != 0 ]]; then
        "$engine" logs "$consumer" >&2 || true
        "$engine" inspect --format '{{json .State}}' "$consumer" >&2 || true
    fi
    "$engine" rm -f "$consumer" >/dev/null 2>&1 || true
    "$engine" image rm "$image" >/dev/null 2>&1 || true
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
use Symfony\Component\Process\Process;

#[AsMessageHandler]
final class ShutdownFixtureHandler
{
    public function __invoke(ShutdownFixtureMessage $message): void
    {
        $directory = '/var/www/html/var/shutdown-ci';
        $process = new Process([
            '/opt/venv/bin/python3',
            '/usr/local/share/runalyze-shutdown-fixture.py',
            $directory,
            $message->id,
        ]);
        $process->setTimeout(60);
        $process->mustRun();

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
cat > "$temporary/shutdown-fixture.py" <<'PY'
import os
import sys
import time
from pathlib import Path

directory = Path(sys.argv[1])
message_id = sys.argv[2]
(directory / f"{message_id}.pid").write_text(str(os.getpid()))
(directory / f"{message_id}.started").write_text("started")
deadline = time.monotonic() + 45
while not (directory / f"{message_id}.release").is_file():
    if time.monotonic() >= deadline:
        raise TimeoutError("Timed out waiting for fixture release")
    time.sleep(0.1)
(directory / f"{message_id}.python-completed").write_text("completed")
PY
printf 'FROM %s\nCOPY ShutdownFixtureMessage.php /var/www/html/src/CoreBundle/Message/\nCOPY ShutdownFixtureHandler.php /var/www/html/src/CoreBundle/MessageHandler/\nCOPY shutdown_fixture.php /var/www/html/config/packages/\nCOPY shutdown-fixture.py /usr/local/share/runalyze-shutdown-fixture.py\n' "$worker_image" > "$temporary/Dockerfile"
"$engine" build "${build_options[@]}" -t "$image" "$temporary"

# Reuse the production worker configuration, network and named volumes.
# Isolate the fixture queue from the real backup/poster/Garmin consumers.
fixture_compose=("$engine" compose --project-name "$project" --env-file "$fixture" -f "$root/docker-compose.prod.yaml")
run_fixture() {
    PROD_POSTER_IMAGE="$image" "${fixture_compose[@]}" run --rm --no-deps --pull never -T worker-poster "$@"
}
# The existing worker cache may contain the normal production container.
# Clear it only after the actual poster worker is stopped.
"${compose[@]}" stop -t 60 worker-poster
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
PROD_POSTER_IMAGE="$image" "${fixture_compose[@]}" run -d --no-deps --pull never --name "$consumer" worker-poster php bin/console messenger:consume shutdown_fixture --time-limit=120 --no-interaction -vv
for ((attempt=0; attempt<100; attempt++)); do
    if "$engine" exec "$consumer" test -f var/shutdown-ci/first.started; then break; fi
    sleep 0.2
done
"$engine" exec "$consumer" test -f var/shutdown-ci/first.started
"$engine" exec "$consumer" test ! -f var/shutdown-ci/first.completed
"$engine" exec "$consumer" test ! -f var/shutdown-ci/second.started
"$engine" exec "$consumer" php /usr/local/bin/runalyze-worker-healthcheck.php
# Deliver SIGTERM without allowing the engine to escalate to SIGKILL.
"$engine" kill --signal TERM "$consumer" >/dev/null
# Confirm the worker handles the signal while the first handler is blocked.
for ((attempt=0; attempt<100; attempt++)); do
    if "$engine" logs "$consumer" 2>&1 | grep -Ei 'Received signal|Stopping worker|stop signal|signal received' >/dev/null; then break; fi
    sleep 0.2
done
"$engine" logs "$consumer" 2>&1 | grep -Ei 'Received signal|Stopping worker|stop signal|signal received'
[[ "$("$engine" inspect --format '{{.State.Running}}' "$consumer")" == true ]]
"$engine" exec "$consumer" bash -euc '
    pid="$(cat var/shutdown-ci/first.pid)"
    [[ "$pid" =~ ^[0-9]+$ && "$pid" != 1 ]]
    test -d "/proc/$pid"
    grep -aq "runalyze-shutdown-fixture.py" "/proc/$pid/cmdline"
    test ! -f var/shutdown-ci/first.python-completed
    test ! -f var/shutdown-ci/second.started
'
"$engine" exec "$consumer" touch var/shutdown-ci/first.release
[[ "$(timeout 30 "$engine" wait "$consumer")" == 0 ]]
[[ "$("$engine" inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$consumer")" == 'exited 0' ]]
# Use an independent container to inspect persisted handler markers and
# the actual Doctrine acknowledgement state after the consumer exits.
run_fixture bash -euc '
    test -f var/shutdown-ci/first.python-completed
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
"$engine" rm "$consumer" >/dev/null
# Do not rerun dependency gates against the already running project.
"${compose[@]}" up -d --no-deps --no-recreate --no-build --pull never worker-poster
worker_id="$("${compose[@]}" ps -q worker-poster)"
[[ "$worker_id" =~ ^[0-9a-f]{12,64}$ ]]
# Use the same probe as the production worker image.
for ((attempt=0; attempt<100; attempt++)); do
    if "$engine" exec "$worker_id" php /usr/local/bin/runalyze-worker-healthcheck.php; then break; fi
    sleep 0.2
done
"$engine" exec "$worker_id" php /usr/local/bin/runalyze-worker-healthcheck.php
echo 'Regular poster worker is ready to handle SIGTERM.'
echo 'In-flight Messenger Python subprocess, SIGTERM, completion, acknowledgement and pending-message checks passed.'
