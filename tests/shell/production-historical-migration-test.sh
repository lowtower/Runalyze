#!/usr/bin/env bash
set -euo pipefail

engine="${1:?Specify docker}"
case "$engine" in
    docker) prefix=runalyze-ci- ;;
    *) exit 2 ;;
esac
cd "$(dirname "$0")/../.."
temporary="$(mktemp -d)"
project="runalyze-history-ci-$$-${temporary##*.}"
project="${project,,}"
compose=("$engine" compose --project-name "$project" --env-file "$temporary/prod.env" -f docker-compose.prod.yaml --profile garmin)
cleanup() {
    local status=$?
    if [[ "$status" != 0 ]]; then
        "${compose[@]}" ps -a >&2 || true
        "${compose[@]}" logs --no-color database-check app db >&2 || true
    fi
    "${compose[@]}" down --volumes --remove-orphans >&2 || true
    rm -rf "$temporary"
}
trap cleanup EXIT
for variable in ${!PROD_@}; do
    unset "$variable"
done
cat > "$temporary/prod.env" <<ENV
PROD_APP_SECRET=fixture-history-secret-not-for-real-use
PROD_DATABASE_PASSWORD=fixture-history-db-password
PROD_DB_ROOT_PASSWORD=fixture-history-root-password
PROD_PUBLIC_URL=https://runalyze.example.invalid
PROD_APP_PORT=0
PROD_APP_IMAGE=${prefix}app:prod
PROD_BACKUP_IMAGE=${prefix}worker:prod
PROD_POSTER_IMAGE=${prefix}worker-poster:prod
PROD_GARMIN_IMAGE=${prefix}worker-garmin:prod
ENV

history=tests/fixtures/historical/2026-10-01
[[ "$(git hash-object "$history/structure.sql")" == 5a740d5fd59126b97b758e8bc6385a09358c0543 ]]
"${compose[@]}" up -d --no-build --wait --wait-timeout 180 db redis
"${compose[@]}" run --rm --no-deps --pull never volume-init
sql() {
    "${compose[@]}" exec -T db bash -euc 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb --batch --skip-column-names --user="$MARIADB_USER" --database="$MARIADB_DATABASE" "$@"' _ "$@"
}
[[ "$(sql --execute='SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')" == 0 ]]
sql < "$history/structure.sql"
sql < "$history/migration-history.sql"
sql <<'SQL'
INSERT INTO runalyze_account (id, username, mail, language, password, salt)
VALUES (1, 'historical_user', 'historical@example.invalid', 'en',
SHA2(CONCAT('fixture-history-password', REPEAT('a',64)),256), REPEAT('a',64));
INSERT INTO runalyze_sport (id, name, accountid) VALUES (1, 'Running', 1);
INSERT INTO runalyze_training (id, sportid, accountid, time, s, distance, title, wind_deg)
VALUES (1, 1, 1, 1720000000, 1800, 5.25, 'Historical activity', 270);
SQL
width() {
    sql --execute="SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='runalyze_account' AND COLUMN_NAME='password'"
}
legacy_hash="$(sql --execute='SELECT password FROM runalyze_account WHERE id=1')"
[[ "$legacy_hash" =~ ^[0-9a-f]{64}$ ]]
[[ "$(width)" == 64 ]]
[[ "$(sql --execute='SELECT COUNT(*) FROM runalyze_migration_versions')" == 65 ]]
snapshot() {
    sql --execute="SELECT a.id,a.username,a.mail,a.salt,s.id,s.name,t.id,t.time,t.s,t.distance,t.title,t.wind_deg FROM runalyze_account a JOIN runalyze_sport s ON s.accountid=a.id JOIN runalyze_training t ON t.accountid=a.id AND t.sportid=s.id WHERE a.id=1"
}
snapshot > "$temporary/before"
[[ -s "$temporary/before" ]]
# The real startup gate must refuse a database with a pending migration.
status=0
timeout 240 "${compose[@]}" up -d --no-build --pull never app > "$temporary/blocked" 2>&1 || status=$?
cat "$temporary/blocked"
[[ "$status" == 1 ]]
check_id="$("${compose[@]}" ps -a -q database-check)"
[[ -n "$check_id" ]]
[[ "$("$engine" inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$check_id")" == 'exited 1' ]]
[[ -z "$("${compose[@]}" ps -q app)" ]]
[[ "$(width)" == 64 ]]

# Execute the pending migrations via the production maintenance helper.
"${compose[@]}" run --rm --no-deps --pull never database-check bash docker/prepare-production-database.sh migrate
[[ "$(width)" == 255 ]]
[[ "$(sql --execute='SELECT COUNT(*) FROM runalyze_migration_versions')" == 69 ]]
[[ "$(sql --execute="SELECT COUNT(*) FROM runalyze_migration_versions WHERE version LIKE '%Version20261101120000'")" == 1 ]]
[[ "$(sql --execute="SELECT COUNT(*) FROM runalyze_migration_versions WHERE version LIKE '%Version20261211180000'")" == 1 ]]
[[ "$(sql --execute="SELECT COUNT(*) FROM runalyze_migration_versions WHERE version LIKE '%Version20261219120000'")" == 1 ]]
[[ "$(sql --execute="SELECT COUNT(*) FROM runalyze_migration_versions WHERE version LIKE '%Version20261222120000'")" == 1 ]]
[[ "$(sql --execute="SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='runalyze_account' AND COLUMN_NAME IN ('suspended', 'authentication_version')")" == 2 ]]
[[ "$(sql --execute="SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='runalyze_account_access_event'")" == 1 ]]
# The migrated tables match the collation of the installation baseline.
[[ "$(sql --execute="SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('runalyze_installation', 'runalyze_account_access_event') AND TABLE_COLLATION='utf8mb3_unicode_ci'")" == 2 ]]
[[ "$(sql --execute='SELECT COUNT(*) FROM runalyze_installation')" == 0 ]]
[[ "$(sql --execute='SELECT password FROM runalyze_account WHERE id=1')" == "$legacy_hash" ]]
snapshot > "$temporary/after"
cmp "$temporary/before" "$temporary/after"
"${compose[@]}" rm -f database-check
timeout 300 "${compose[@]}" up -d --no-build --pull never --wait --wait-timeout 180 app worker-backup worker-poster worker-garmin

# Exercise Symfony's migration-aware password hasher with the production algorithms.
# No password upgrade is simulated in SQL: the real repository persists it.
"${compose[@]}" exec -T --user www-data app php <<'PHP'
<?php
require 'vendor/autoload.php';

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Sha256SaltedEncoder;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasher;

new Symfony\Component\Dotenv\Dotenv()->bootEnv('.env');
$kernel = new App\Kernel('prod', false);
$kernel->boot();
$manager = $kernel->getContainer()->get('doctrine')->getManager();
$repository = $manager->getRepository(Account::class);
$account = $repository->findOneBy(['username' => 'historical_user']);
$hasher = new UserPasswordHasher(new PasswordHasherFactory([
    Account::class => ['algorithm' => 'auto', 'migrate_from' => ['legacy_sha256salted']],
    'legacy_sha256salted' => new Sha256SaltedEncoder(),
]));
if ($account === null || !$hasher->isPasswordValid($account, 'fixture-history-password') || !$hasher->needsRehash($account)) {
    throw new RuntimeException('Legacy password could not be verified or did not require migration.');
}
$repository->upgradePassword($account, $hasher->hashPassword($account, 'fixture-history-password'));
$manager->clear();
$account = $repository->findOneBy(['username' => 'historical_user']);
if ($account === null || !$hasher->isPasswordValid($account, 'fixture-history-password') || $hasher->needsRehash($account)) {
    throw new RuntimeException('Persisted modern password is invalid.');
}
$kernel->shutdown();
PHP
new_hash="$(sql --execute='SELECT password FROM runalyze_account WHERE id=1')"
[[ "$new_hash" != "$legacy_hash" && "$new_hash" == '$'* ]]
snapshot > "$temporary/after"
cmp "$temporary/before" "$temporary/after"
endpoint="$("${compose[@]}" port app 80)"
[[ "$endpoint" =~ ^127\.0\.0\.1:[0-9]+$ ]]
curl --noproxy '*' -fsS --max-time 20 -H 'Host: runalyze.example.invalid' "http://$endpoint/en/login" > "$temporary/login"
grep -Fq 'name="_csrf_token"' "$temporary/login"
echo 'Historical schema migration, data preservation, password rehash and production startup checks passed.'
