#!/usr/bin/env bash
set -euo pipefail

project="$1"
fixture="$2"
engine="$3"
case "$engine" in
    docker) [[ "$project" =~ ^runalyze-startup-ci-[0-9]+-[a-z0-9]+$ ]] ;;
    podman)
        [[ "$project" =~ ^runalyze-podman-ci-[0-9]+-[a-z0-9]+$ ]]
        [[ "$(id -u)" != 0 && "$(podman info --format '{{.Host.Security.Rootless}}')" == true ]]
        ;;
    *) exit 2 ;;
esac
cd "$(dirname "$0")/../.."
compose=("$engine" compose --project-name "$project" --env-file "$fixture" -f docker-compose.prod.yaml --profile garmin)
query() {
    "${compose[@]}" exec -T db bash -euc 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb --batch --skip-column-names --user="$MARIADB_USER" --database="$MARIADB_DATABASE" --execute="$1"' _ "$1"
}
[[ "$(query 'SELECT COUNT(*) FROM messenger_messages')" == 0 ]]
[[ "$(query "SELECT COUNT(*) FROM runalyze_notification WHERE messageType = 2 AND data = '0'")" == 0 ]]

# Persist a deterministic GPS route through the actual production ORM.
# The poster worker receives an ordinary message, without a test handler.
"${compose[@]}" exec -T --user www-data app php <<'PHP'
<?php
require 'vendor/autoload.php';

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Message\PosterGenerationMessage;

new Symfony\Component\Dotenv\Dotenv()->bootEnv('.env');
$kernel = new App\Kernel('prod', false);
$kernel->boot();
$container = $kernel->getContainer();
$manager = $container->get('doctrine')->getManager();
$account = $manager->getRepository(Account::class)->findOneBy(['username' => 'smoke_user']);
if ($account === null) {
    throw new RuntimeException('Missing smoke test account.');
}
$sport = $manager->getRepository(Sport::class)->findOneBy(['account' => $account, 'name' => 'Running']);
if ($sport === null) {
    throw new RuntimeException('Missing running sport.');
}

$latitudes = [];
$longitudes = [];
for ($i = 0; $i <= 100; ++$i) {
    $angle = 2 * M_PI * $i / 100;
    $latitudes[] = 50.0 + 0.003 * sin($angle);
    $longitudes[] = 8.0 + 0.004 * cos($angle);
}
$route = new Route()
    ->setAccount($account)
    ->setDistance(2.0)
    ->setLatitudesAndLongitudes($latitudes, $longitudes);
$training = new Training()
    ->setAccount($account)
    ->setSport($sport)
    ->setTime(strtotime('2024-06-15T10:00:00+00:00'))
    ->setDistance(2.0)
    ->setS(720.0)
    ->setTitle('Poster fixture')
    ->setRoute($route);
$manager->persist($route);
$manager->persist($training);
$manager->flush();

$container->get('messenger.default_bus')->dispatch(new PosterGenerationMessage(
    $account->getId(), 2024, ['grid'], $sport->getId(), 'GPS fixture', '4000',
    '#000000', '#FF0000', '#FFFFFF', '#00FF00'
));
$kernel->shutdown();
PHP

account_id="$(query "SELECT id FROM runalyze_account WHERE username = 'smoke_user'")"
[[ "$account_id" =~ ^[0-9]+$ ]]
for ((attempt=0; attempt<90; attempt++)); do
    if [[ "$(query 'SELECT COUNT(*) FROM messenger_messages')" == 0 ]]; then
        break
    fi
    sleep 2
done
[[ "$(query 'SELECT COUNT(*) FROM messenger_messages')" == 0 ]]
if [[ "$(query "SELECT COUNT(*) FROM runalyze_notification WHERE account_id = $account_id AND messageType = 2 AND data = '0'")" != 1 ]]; then
    query "SELECT messageType, data FROM runalyze_notification WHERE account_id = $account_id" >&2
    "${compose[@]}" logs --no-color worker-poster >&2
    echo 'Poster generation did not report success.' >&2
    exit 1
fi

# Check the PNG from the app container, not the generating worker.
"${compose[@]}" exec -T --user www-data app php -- "$account_id" <<'PHP'
<?php
$files = glob('data/poster/' . $argv[1] . '-Running-2024-grid-4000-*.png');
if (count($files) !== 1) {
    throw new RuntimeException('Expected exactly one account-specific poster.');
}
$file = $files[0];
$header = file_get_contents($file, false, null, 0, 8);
$size = getimagesize($file);
if ($header !== "\x89PNG\r\n\x1a\n" || $size === false || $size[2] !== IMAGETYPE_PNG || $size[0] <= 0 || $size[1] !== 4000) {
    throw new RuntimeException('Unexpected PNG signature or image dimensions.');
}
printf("Production GPS poster: %d x %d pixels, %d bytes.\n", $size[0], $size[1], filesize($file));
PHP
"${compose[@]}" exec -T worker-poster bash -euc '
    test -d var/tmp
    test -z "$(find var/tmp -mindepth 1 -print -quit)"
    test -z "$(find var/poster -name "*.svg" -print -quit)"
    php /usr/local/bin/runalyze-worker-healthcheck.php
'
echo 'Production GPS poster rendering, notification, acknowledgement and cleanup checks passed.'
