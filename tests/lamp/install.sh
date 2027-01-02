#!/usr/bin/env bash
# Runs inside the container of tests/shell/lamp-installation-test.sh and follows docs/lamp-installation.md.
set -euo pipefail

password=lamp-fixture-password
url=https://runalyze.example.org
fixtures=/source/tests/testfiles
api_status() {
    curl --silent --show-error --insecure --output /tmp/api --write-out '%{http_code}' \
        --user "admin:$1" --form "file1=@$fixtures/$2" "$url/api/import/activity"
}
expect() {
    if [[ "$2" != "$3" ]]; then
        echo "Expected $1 to be '$2', got '$3'." >&2
        tail -n 20 /var/log/apache2/runalyze_error.log var/log/*.log >&2 || true
        exit 1
    fi
    echo "OK: $1"
}
console() {
    sudo -u www-data php bin/console --no-interaction "$@"
}
activities() {
    mariadb --skip-column-names --batch runalyze --execute='SELECT COUNT(*) FROM runalyze_training'
}
page() {
    curl --silent --show-error --insecure --cookie /tmp/cookies --cookie-jar /tmp/cookies \
        --header "Origin: $url" --write-out '%{http_code}' "$@"
}

echo '127.0.0.1 runalyze.example.org' >> /etc/hosts
service mariadb start
mariadb <<SQL
CREATE DATABASE runalyze CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER runalyze@127.0.0.1 IDENTIFIED BY '$password';
GRANT ALL PRIVILEGES ON runalyze.* TO runalyze@127.0.0.1;
SQL

mkdir /var/www/runalyze
cp -R /source/. /var/www/runalyze
cd /var/www/runalyze
git init --quiet
git add .
git -c user.name=CI -c user.email=ci@example.org commit --quiet --message=Installation
php bin/prepare-runtime-directories.php
chown -R www-data:www-data data var

install -m 640 -g www-data .env.dist .env.local
sed -i \
    -e "s|^APP_SECRET=.*|APP_SECRET=$(php -r 'echo bin2hex(random_bytes(32));')|" \
    -e "s|^DATABASE_PASSWORD=.*|DATABASE_PASSWORD=$password|" \
    .env.local

composer install --no-dev --no-scripts --optimize-autoloader --no-interaction --no-progress
php bin/download-data.php timezone
env GOBIN=/usr/local/bin CGO_ENABLED=0 go install -C tools/fit-decoder -trimpath .

console cache:clear
console runalyze:install --dry-run | tee /tmp/check
grep -Fq 'Preview only' /tmp/check
expect 'the number of tables after a preview' 0 "$(mariadb -N runalyze -e 'SHOW TABLES' | wc -l)"
# Ubuntu 26.04 has an older release of PHP 8.5, which only causes a warning.
grep -Eq 'All requirements are fulfilled|There were some warnings' /tmp/check
grep -Eq 'database prefix is not used \.\.\. info' /tmp/check
grep -Eq 'are writable \.\.\. info' /tmp/check
install -m 600 -o www-data /dev/null /run/runalyze-password
echo "$password" > /run/runalyze-password
console runalyze:install --username=admin --email=admin@example.org --password-file=/run/runalyze-password
rm /run/runalyze-password

console runalyze:system:status --format=json > /tmp/installation-status.json
php -r '
    $status = json_decode(file_get_contents("/tmp/installation-status.json"), true, flags: JSON_THROW_ON_ERROR);
    exit($status["databaseAvailable"] === true && $status["pendingMigrations"] === 0
        && $status["failedJobs"] === 0 && $status["unwritableDirectories"] === []
        && $status["timezoneIndexAvailable"] === true ? 0 : 1);
'
# Use a separate database to exercise a failure after account and default-data writes.
mariadb <<'SQL'
CREATE DATABASE runalyze_setup_retry CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON runalyze_setup_retry.* TO runalyze@127.0.0.1;
SQL
retry_console() {
    sudo -u www-data env DATABASE_NAME=runalyze_setup_retry php bin/console --no-interaction "$@"
}
retry_console runalyze:install:database --prepare-admin
mariadb runalyze_setup_retry <<'SQL'
CREATE TABLE runalyze_retry_marker (id INT NOT NULL);
INSERT INTO runalyze_retry_marker VALUES (42);
CREATE TRIGGER reject_initial_sport BEFORE INSERT ON runalyze_sport
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixture-only-database-error';
SQL
retry_password=fixture-only-admin-retry-password
install -m 600 -o www-data /dev/null /run/runalyze-retry-password
echo "$retry_password" > /run/runalyze-retry-password
status=0
retry_console runalyze:install --skip=filesystem --username=retry-owner --email=retry-owner@example.org \
    --password-file=/run/runalyze-retry-password > /tmp/failed-admin-setup 2>&1 || status=$?
expect 'the exit code after a failed administrator transaction' 1 "$status"
grep -Fq 'Could not create the first administrator' /tmp/failed-admin-setup
expect 'the password in the failed setup output' 0 "$(grep -Fc "$retry_password" /tmp/failed-admin-setup || true)"
expect 'database error details in the failed setup output' 0 "$(grep -Fc 'fixture-only-database-error' /tmp/failed-admin-setup || true)"
expect 'setup remains pending after rollback' 1 "$(mariadb -N runalyze_setup_retry -e 'SELECT pending FROM runalyze_installation WHERE id = 1')"
for table in account equipment_type plugin sport conf; do
    expect "the number of ${table} rows after rollback" 0 "$(mariadb -N runalyze_setup_retry -e "SELECT COUNT(*) FROM runalyze_${table}")"
done
mariadb runalyze_setup_retry -e 'DROP TRIGGER reject_initial_sport'
retry_console runalyze:install --skip=filesystem --username=retry-owner --email=retry-owner@example.org \
    --password-file=/run/runalyze-retry-password
rm /run/runalyze-retry-password
expect 'the administrator after retry' 2 "$(mariadb -N runalyze_setup_retry -e "SELECT role FROM runalyze_account WHERE username = 'retry-owner'")"
expect 'the marker after retry' 42 "$(mariadb -N runalyze_setup_retry -e 'SELECT id FROM runalyze_retry_marker')"
expect 'the number of sports after retry' 5 "$(mariadb -N runalyze_setup_retry -e 'SELECT COUNT(*) FROM runalyze_sport')"
expect 'the pending state after retry' 0 "$(mariadb -N runalyze_setup_retry -e 'SELECT pending FROM runalyze_installation WHERE id = 1')"
expect 'the administrator in the original database' 1 "$(mariadb -N runalyze -e 'SELECT COUNT(*) FROM runalyze_account')"
if grep -RFq -- "$retry_password" var/log || grep -RFq 'fixture-only-database-error' var/log; then
    echo 'Sensitive details found in the application logs.' >&2
    exit 1
fi
mariadb -e 'REVOKE ALL PRIVILEGES ON runalyze_setup_retry.* FROM runalyze@127.0.0.1; DROP DATABASE runalyze_setup_retry'

status=0
sudo -u www-data env DATABASE_NAME=runalyze_missing_installation php bin/console --no-interaction \
    runalyze:install --dry-run > /tmp/unavailable-install 2>&1 || status=$?
expect 'the exit code for an unavailable installation database' 1 "$status"
grep -Fq 'Could not inspect the database' /tmp/unavailable-install
expect 'connection details in the unavailable database output' 0 "$(grep -Fc 'runalyze_missing_installation' /tmp/unavailable-install || true)"

chmod 0555 var/tmp
status=0
console runalyze:system:status > /tmp/unwritable-status || status=$?
chmod 0755 var/tmp
expect 'the exit code for an unwritable directory' 1 "$status"
grep -Fq 'var/tmp/' /tmp/unwritable-status

cp deploy/lamp/runalyze.ini /etc/php/8.5/mods-available/runalyze.ini
phpenmod runalyze
cp deploy/lamp/crontab /etc/cron.d/runalyze

openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj /CN=runalyze.example.org \
    -keyout /etc/ssl/private/runalyze.key -out /etc/ssl/certs/runalyze.pem 2> /dev/null
cp deploy/lamp/apache.conf /etc/apache2/sites-available/runalyze.conf
a2enmod --quiet headers http2 proxy_fcgi rewrite setenvif ssl
a2enconf --quiet php8.5-fpm
a2ensite --quiet runalyze
service php8.5-fpm start
service apache2 restart

console doctrine:migrations:up-to-date
[[ -z "$(find . -xdev -path ./data -prune -o -path ./var -prune -o -user www-data -print -quit)" ]]
expect 'the redirect to HTTPS' 301 "$(curl --silent --output /dev/null --write-out '%{http_code}' http://runalyze.example.org/)"
expect 'the request for .env.local' 404 "$(curl --silent --insecure --output /dev/null --write-out '%{http_code}' "$url/.env.local")"
expect 'a request for an unknown host name' 400 "$(curl --silent --insecure --output /dev/null --write-out '%{http_code}' --header 'Host: other.example.net' "$url/en/login")"

headers() {
    curl --silent --insecure --output /dev/null --dump-header - --write-out 'HTTP version: %{http_version}' "$url/$1" | tr -d '\r'
}
headers en/login > /tmp/headers
for line in 'strict-transport-security: max-age=31536000' 'x-content-type-options: nosniff' \
    'referrer-policy: strict-origin-when-cross-origin' "content-security-policy: script-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'self'" 'HTTP version: 2'; do
    expect "$line" "$line" "$(grep -iFx "$line" /tmp/headers)"
done
expect 'no limit for embedding shared activities' 0 "$(headers shared/unknown | grep -ic frame-ancestors || true)"

page --output /tmp/login "$url/en/login" > /dev/null
token="$(sed -nE 's/.*name="_csrf_token"[^>]*value="([^"]*)".*/\1/p' /tmp/login)"
page --output /dev/null --data-urlencode _username=admin --data-urlencode "_password=$password" \
    --data-urlencode "_csrf_token=$token" "$url/en/login_check" > /dev/null
expect 'the dashboard after signing in' 200 "$(page --output /dev/null "$url/dashboard")"
page --output /dev/null --dump-header /tmp/admin-headers "$url/admin/system" > /dev/null
expect 'the stricter referrer policy of the administration' 'referrer-policy: no-referrer' \
    "$(tr -d '\r' < /tmp/admin-headers | grep -i '^referrer-policy')"

expect 'an import with a wrong password' 401 "$(api_status wrong fit/Fenix-2.fit)"
expect 'an import' 200 "$(api_status "$password" fit/Fenix-2.fit)"
expect 'the number of activities' 1 "$(activities)"

apt-get update --quiet=2
apt-get install --quiet=2 --no-install-recommends gcc libc6-dev libcurl4-openssl-dev libprotobuf-c-dev libusb-1.0-0-dev > /dev/null
tools/ttbincnv/build.sh /usr/local/bin/ttbincnv
expect 'an import of a TomTom file' 200 "$(api_status "$password" ttbin/Running.ttbin)"
expect 'the number of activities with the TomTom file' 2 "$(activities)"

service cron start
expect 'the backup request' 200 "$(page --location --output /dev/null \
    --data 'backup_export[fileFormat]=json' --data 'backup_export[_token]=csrf-token' "$url/tools/backup")"
for _ in {1..90}; do
    backup="$(find data/backup-tool/backup -name '*.json.gz' -print -quit)"
    [[ -z "$backup" ]] || break
    sleep 1
done
expect 'the owner of the backup created by cron' www-data "$(stat --format=%U "$backup")"
console messenger:stats
[[ ! -e var/log/prod.log ]]
expect 'the error output of the daily job, without its schedule' '' \
    "$(sudo -u www-data sh -c "$(sed -n 's/^15 3 \* \* \* www-data //p' /etc/cron.d/runalyze)" 2>&1)"

console_steps() {
    composer install --no-dev --no-scripts --optimize-autoloader --no-interaction --no-progress --quiet
    env GOBIN=/usr/local/bin CGO_ENABLED=0 go install -C tools/fit-decoder -trimpath .
    console cache:clear --quiet
}

# Update with a pending fixture migration that writes directly to the database.
expect 'local changes before the update' '' "$(git status --porcelain --untracked-files=no)"
echo 'MAINTENANCE=true' >> .env.local
mv /etc/cron.d/runalyze /root/runalyze.cron
sudo -u www-data flock var/worker.lock true
saved="$(deploy/lamp/backup.sh --include-source /var/backups/runalyze)"
(cd "$saved" && sha256sum --check SHA256SUMS)
expect 'the page during maintenance' 503 "$(page --output /dev/null "$url/dashboard")"
previous="$(cat "$saved/revision")"
tar -xOzf "$saved/source.tar.gz" composer.lock | cmp - composer.lock
cat > migrations/Version20990101000000.php <<'PHP'
<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20990101000000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->connection->executeStatement('CREATE TABLE runalyze_update_preview_fixture (id INT NOT NULL)');
    }
}
PHP
git add migrations/Version20990101000000.php
git -c user.name=CI -c user.email=ci@example.org commit -qm Update
release="$(git rev-parse HEAD)"
git switch --quiet --detach "$previous"
git merge-base --is-ancestor "$previous" "$release"
git switch --quiet --detach "$release"
console_steps
database_before="$(mariadb-dump --single-transaction --skip-comments --skip-dump-date runalyze | sha256sum)"
configuration_before="$(sha256sum .env.local)"
revision_before="$(git rev-parse HEAD)"
console runalyze:update --dry-run > /tmp/update-preview
grep -Fq 'Preview only' /tmp/update-preview
grep -Fq 'Version20990101000000' /tmp/update-preview
expect 'database password in the update preview' 0 "$(grep -Fc "$password" /tmp/update-preview || true)"
expect 'the database after an update preview' "$database_before" "$(mariadb-dump --single-transaction --skip-comments --skip-dump-date runalyze | sha256sum)"
expect 'the configuration after an update preview' "$configuration_before" "$(sha256sum .env.local)"
expect 'the revision after an update preview' "$revision_before" "$(git rev-parse HEAD)"
[[ ! -e /etc/cron.d/runalyze && -f /root/runalyze.cron ]]
expect 'the page after an update preview' 503 "$(page --output /dev/null "$url/dashboard")"
console runalyze:update
expect 'the fixture migration was applied' 1 "$(mariadb -N runalyze -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'runalyze_update_preview_fixture'")"
console doctrine:migrations:up-to-date

# A non-transactional migration may commit DDL before a later statement fails.
cat > migrations/Version20990102000000.php <<'PHP'
<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20990102000000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->connection->executeStatement('CREATE TABLE runalyze_failed_update_fixture (id INT PRIMARY KEY)');
        $this->connection->executeStatement('INSERT INTO runalyze_failed_update_fixture VALUES (1), (1)');
    }
}
PHP
git add migrations/Version20990102000000.php
git -c user.name=CI -c user.email=ci@example.org commit -qm "Fail after DDL"
console cache:clear --quiet
if console runalyze:update > /tmp/failed-update 2>&1; then
    echo 'The failing migration unexpectedly succeeded.' >&2
    exit 1
fi
expect 'the partially committed migration' 1 "$(mariadb -N runalyze -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'runalyze_failed_update_fixture'")"
[[ ! -e /etc/cron.d/runalyze && -f /root/runalyze.cron ]]
expect 'the page after a failed migration' 503 "$(page --output /dev/null "$url/dashboard")"
expect 'the access rights of the backup' '700 root' "$(stat --format='%a %U' "$saved")"
expect 'the sessions in the backup' 0 "$(tar --list --file="$saved/files.tar.gz" | grep -c 'sess_' || true)"

# "Restore", after losing the data and with the paused schedule of a newer revision.
echo '# Schedule of a newer revision' >> /root/runalyze.cron
mariadb runalyze --execute='DELETE FROM runalyze_training'
rm "$backup"
service apache2 stop
git switch --quiet --detach "$(cat "$saved/revision")"
expect 'the restored revision' "$previous" "$(git rev-parse HEAD)"
[[ ! -e migrations/Version20990101000000.php && ! -e migrations/Version20990102000000.php ]]
mariadb --execute='DROP DATABASE runalyze; CREATE DATABASE runalyze CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
zcat "$saved/database.sql.gz" | mariadb runalyze
rm -r data
tar --extract --gzip --preserve-permissions --file="$saved/files.tar.gz"
console_steps
sed -i '/^MAINTENANCE=true$/d' .env.local
cp deploy/lamp/crontab /etc/cron.d/runalyze
rm /root/runalyze.cron
service apache2 start
console doctrine:migrations:up-to-date
expect 'the number of restored activities' 2 "$(activities)"
expect 'the partially committed table after restore' 0 "$(mariadb -N runalyze -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'runalyze_failed_update_fixture'")"
cmp deploy/lamp/crontab /etc/cron.d/runalyze

expect 'the owner of the restored files' www-data "$(stat --format=%U "$backup")"
expect 'the access rights of the restored configuration' '640 root www-data' "$(stat --format='%a %U %G' .env.local)"
expect 'an import into the restored installation' 200 "$(api_status "$password" fit/FR630-with-lth.fit)"
expect 'the number of activities after the import' 3 "$(activities)"
