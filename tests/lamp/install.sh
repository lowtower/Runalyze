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
mkdir -p data/{backup-tool/{backup,import},cache,import,poster,sessions,views} \
    var/{cache,email,log,poster,queue,sessions,tmp}
chown -R www-data:www-data data var

install -m 640 -g www-data .env.dist .env.local
sed -i \
    -e "s|^APP_SECRET=.*|APP_SECRET=$(php -r 'echo bin2hex(random_bytes(32));')|" \
    -e "s|^DATABASE_PASSWORD=.*|DATABASE_PASSWORD=$password|" \
    .env.local

composer install --no-dev --no-scripts --optimize-autoloader --no-interaction --no-progress
env GOBIN=/usr/local/bin CGO_ENABLED=0 go install -C tools/fit-decoder -trimpath .

console cache:clear
console runalyze:install:check | tee /tmp/check
# Ubuntu 26.04 has an older release of PHP 8.5, which only causes a warning.
grep -Eq 'All requirements are fulfilled|There were some warnings' /tmp/check
grep -Eq 'database prefix is not used \.\.\. info' /tmp/check
grep -Eq 'are writable \.\.\. info' /tmp/check
console runalyze:install:database --prepare-admin
console messenger:setup-transports
install -m 600 -o www-data /dev/null /run/runalyze-password
echo "$password" > /run/runalyze-password
console runalyze:install:admin --username=admin --email=admin@example.org --password-file=/run/runalyze-password
rm /run/runalyze-password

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
    --data 'backup_export[fileFormat]=json' --data 'backup_export[_token]=csrf-token' "$url/my/tools/backup")"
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

# "Update", without new code.
expect 'the changed files that would stop git pull' '' "$(git status --porcelain --untracked-files=no)"
echo 'MAINTENANCE=true' >> .env.local
mv /etc/cron.d/runalyze /root/runalyze.cron
sudo -u www-data flock var/worker.lock true
saved="$(deploy/lamp/backup.sh /var/backups/runalyze)"
expect 'the page during maintenance' 503 "$(page --output /dev/null "$url/dashboard")"
console_steps
console doctrine:migrations:migrate
console messenger:setup-transports
expect 'the access rights of the backup' '700 root' "$(stat --format='%a %U' "$saved")"
expect 'the sessions in the backup' 0 "$(tar --list --file="$saved/files.tar.gz" | grep -c 'sess_' || true)"

# "Restore", after losing the data.
mariadb runalyze --execute='DELETE FROM runalyze_training'
rm "$backup"
service apache2 stop
git checkout --quiet "$(cat "$saved/revision")"
mariadb --execute='DROP DATABASE runalyze; CREATE DATABASE runalyze CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
zcat "$saved/database.sql.gz" | mariadb runalyze
rm -r data
tar --extract --gzip --preserve-permissions --file="$saved/files.tar.gz"
console_steps
sed -i '/^MAINTENANCE=true$/d' .env.local
mv /root/runalyze.cron /etc/cron.d/runalyze
service apache2 start
console doctrine:migrations:up-to-date
expect 'the number of restored activities' 2 "$(activities)"
expect 'the owner of the restored files' www-data "$(stat --format=%U "$backup")"
expect 'the access rights of the restored configuration' '640 root www-data' "$(stat --format='%a %U %G' .env.local)"
expect 'an import into the restored installation' 200 "$(api_status "$password" fit/FR630-with-lth.fit)"
expect 'the number of activities after the import' 3 "$(activities)"

maintenance=deploy/lamp/maintenance.sh
reject() {
    if "$maintenance" "$@" > /tmp/maintenance.log 2>&1; then
        echo "Unexpected success: $*" >&2
        exit 1
    fi
    cat /tmp/maintenance.log
}

# Use local releases so the test never fetches code from the project.
initial="$(git rev-parse HEAD)"
git config user.name CI
git config user.email ci@example.org
git remote add origin .
cat > migrations/Version20990101000000.php <<'PHP'
<?php

namespace Runalyze\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20990101000000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE lamp_release (id INT PRIMARY KEY)');
    }
}
PHP
git add migrations/Version20990101000000.php
git commit --quiet --message='Add a pending migration'
git tag lamp-release
release="$(git rev-parse HEAD)"
sed -e 's/20990101/20990102/' -e 's/lamp_release/lamp_partial/' \
    -e "/CREATE TABLE/a\\        \$this->addSql('INSERT INTO lamp_partial VALUES (1), (1)');" \
    migrations/Version20990101000000.php > migrations/Version20990102000000.php
git add migrations/Version20990102000000.php
git commit --quiet --message='Fail after MariaDB commits a schema change'
broken="$(git rev-parse HEAD)"
git rm --quiet tools/fit-decoder/go.mod
git commit --quiet --message='Omit the FIT decoder module'
incomplete="$(git rev-parse HEAD)"
git branch -f main "$incomplete"
git commit --quiet --allow-empty --message='Unreleased changes'
unreleased="$(git rev-parse HEAD)"
git switch --detach "$initial"

cp .env.local /root/before-verify.env
flock -s . "$maintenance" verify "$saved"
expect 'the revision after verification' "$initial" "$(git rev-parse HEAD)"
expect 'the activities after verification' 3 "$(activities)"
cmp /root/before-verify.env .env.local
cmp deploy/lamp/crontab /etc/cron.d/runalyze

invalid=/var/backups/runalyze/invalid
cp -a "$saved" "$invalid"
gzip -c /dev/null > "$invalid/database.sql.gz"
(cd "$invalid" && sha256sum revision database.sql.gz files.tar.gz > SHA256SUMS)
reject verify "$invalid"
grep -Fq 'Cannot read the database dump or it contains no table definitions.' /tmp/maintenance.log
reject restore "$invalid" --dry-run
grep -Fq 'Cannot read the database dump or it contains no table definitions.' /tmp/maintenance.log
reject restore "$invalid" --confirm-restore
grep -Fq 'Cannot read the database dump or it contains no table definitions.' /tmp/maintenance.log
expect 'temporary directories after verification' '' "$(find . -maxdepth 1 -name '.restore.*')"

login_backup=/var/backups/runalyze/login-check
cp -a "$saved" "$login_backup"
mkdir /root/login-check
tar -xzf "$saved/files.tar.gz" -C /root/login-check
login_fixture() (
    cd /root/login-check
    sed -i '/^DATABASE_PASSWORD=/d' .env.local
    printf '%s\n' "$@" >> .env.local
    tar -czf "$login_backup/files.tar.gz" data .env.local
    cd "$login_backup"
    sha256sum revision database.sql.gz files.tar.gz > SHA256SUMS
)

login_fixture "DATABASE_PASSWORD='$password'"
"$maintenance" restore "$login_backup" --dry-run > /tmp/quoted-preview
login_fixture 'DATABASE_PASSWORD=expired-fixture-password'
"$maintenance" verify "$login_backup"
for mode in --dry-run --confirm-restore; do
    reject restore "$login_backup" "$mode"
    grep -Fq 'Cannot connect with the saved database credentials.' /tmp/maintenance.log
    if grep -Fq 'expired-fixture-password' /tmp/maintenance.log; then
        echo 'The restore check exposed the saved password.' >&2
        exit 1
    fi
done
login_fixture
reject restore "$login_backup" --dry-run
login_fixture 'DATABASE_PASSWORD='
reject restore "$login_backup" --dry-run
login_fixture 'DATABASE_PASSWORD="unclosed-fixture-password'
reject restore "$login_backup" --dry-run
if grep -Fq 'unclosed-fixture-password' /tmp/maintenance.log; then
    echo 'The restore check exposed the malformed password.' >&2
    exit 1
fi
login_fixture 'DATABASE_PASSWORD=unused' "DATABASE_PASSWORD=$password"
reject restore "$login_backup" --dry-run
expect 'the activities after a rejected database login' 3 "$(activities)"
expect 'the site after a rejected database login' 200 "$(page --output /dev/null "$url/en/login")"
expect 'temporary directories after a rejected login' '' "$(find . -maxdepth 1 -name '.restore.*')"
cmp /root/before-verify.env .env.local
cmp deploy/lamp/crontab /etc/cron.d/runalyze

reject update "$unreleased"
grep -Fq 'Release is not on origin/main.' /tmp/maintenance.log

reject update --dry-run
reject update lamp-release --unknown
reject update "$incomplete" --dry-run
grep -Fq 'Missing release file: tools/fit-decoder/go.mod' /tmp/maintenance.log
reject update "$incomplete"
grep -Fq 'Missing release file: tools/fit-decoder/go.mod' /tmp/maintenance.log

find /var/backups/runalyze -mindepth 1 -maxdepth 1 | sort > /tmp/before-preview
flock -s . "$maintenance" update lamp-release --dry-run > /tmp/update-preview
grep -Fxq "Current revision: $initial" /tmp/update-preview
grep -Fxq "Target revision: $release" /tmp/update-preview
grep -Fq 'migrations/Version20990101000000.php' /tmp/update-preview
expect 'the revision after the update preview' "$initial" "$(git rev-parse HEAD)"
expect 'the pending migration after the preview' '' "$(mariadb -N runalyze -e "SHOW TABLES LIKE 'lamp_release'")"
cmp /tmp/before-preview <(find /var/backups/runalyze -mindepth 1 -maxdepth 1 | sort)
cmp /root/before-verify.env .env.local
cmp deploy/lamp/crontab /etc/cron.d/runalyze
[[ ! -e /etc/cron.d/runalyze.disabled ]]
expect 'the site after the update preview' 200 "$(page --output /dev/null "$url/en/login")"

reject status extra
reject update HEAD
reject restore "$saved"
reject restore "$saved" --dry-run --confirm-restore
reject restore "$saved" --confirm-restore --dry-run
if flock /var/backups/runalyze "$maintenance" restore "$saved" --dry-run > /tmp/busy-preview 2>&1; then
    echo 'Restore preview ignored the backup rotation lock.' >&2
    exit 1
fi
grep -Fq 'Backup rotation is in progress.' /tmp/busy-preview
flock -s . "$maintenance" restore "$saved" --dry-run > /tmp/restore-preview 2>&1
grep -Fxq "Target revision: $initial" /tmp/restore-preview
grep -Fq 'The saved .env.local differs' /tmp/restore-preview
grep -Fq 'MAINTENANCE=true' /tmp/restore-preview
if grep -Fq "$password" /tmp/restore-preview; then
    echo 'The restore preview exposed the database password.' >&2
    exit 1
fi
expect 'the activities after the restore preview' 3 "$(activities)"
expect 'temporary directories after the restore preview' '' "$(find . -maxdepth 1 -name '.restore.*')"
cmp /tmp/before-preview <(find /var/backups/runalyze -mindepth 1 -maxdepth 1 | sort)
cmp /root/before-verify.env .env.local
cmp deploy/lamp/crontab /etc/cron.d/runalyze
reject update "$initial"
expect 'the site after rejected commands' 200 "$(page --output /dev/null "$url/en/login")"
reject resume
ln -s missing data/unsupported-link
reject update lamp-release
grep -Fq 'Expected regular files and directories in the backup.' /tmp/maintenance.log
rm data/unsupported-link
"$maintenance" status > /tmp/paused-status
grep -Fxq 'Safety backup interrupted. Resume available.' /tmp/paused-status
expect 'the revision after a failed safety backup' "$initial" "$(git rev-parse HEAD)"
git switch --detach "$release"
reject resume
grep -Fq 'Cannot resume this installation.' /tmp/maintenance.log
git switch --detach "$initial"
reject resume extra
"$maintenance" resume
cmp deploy/lamp/crontab /etc/cron.d/runalyze
cmp /root/before-verify.env .env.local
expect 'the activities after resuming' 3 "$(activities)"
expect 'the site after resuming' 200 "$(page --output /dev/null "$url/en/login")"

"$maintenance" update lamp-release
"$maintenance" status > /tmp/updated-status
grep -Fxq 'Schedule: installed' /tmp/updated-status
expect 'the selected release' "$release" "$(git rev-parse HEAD)"
expect 'the migrated table' lamp_release "$(mariadb -N runalyze -e "SHOW TABLES LIKE 'lamp_release'")"
expect 'the site after the update' 200 "$(page --output /dev/null "$url/en/login")"
reject update "$initial"

cp .env.local /root/expected.env
reject update "$broken"
expect 'the partially committed migration' lamp_partial "$(mariadb -N runalyze -e "SHOW TABLES LIKE 'lamp_partial'")"
expect 'the disabled schedule' no "$(test -f /etc/cron.d/runalyze && echo yes || echo no)"
if curl --silent --insecure "$url/en/login" > /dev/null; then
    echo 'Apache still accepts requests after a failed migration.' >&2
    exit 1
fi
reported="$(sed -n 's/^Safety backup: //p' /tmp/maintenance.log)"
"$maintenance" status > /tmp/interrupted-status
grep -Fxq "Checked out: $broken" /tmp/interrupted-status
grep -Fxq 'Schedule: paused' /tmp/interrupted-status
before_failure="$(sed -n 's/^Pre-update backup: //p' /tmp/interrupted-status)"
expect 'the recorded pre-update backup' "$reported" "$before_failure"
mv "$before_failure" "$before_failure.unavailable"
reject status
grep -Fq 'The recorded backup directory is unavailable.' /tmp/maintenance.log
mv "$before_failure.unavailable" "$before_failure"
"$maintenance" verify "$before_failure"
expect 'the saved revision before the failure' "$release" "$(cat "$before_failure/revision")"

mariadb runalyze -e 'DELETE FROM runalyze_training'
rm "$backup"
echo 'TEST_ONLY=changed' >> .env.local
"$maintenance" restore "$before_failure" --dry-run > /tmp/recovery-preview
grep -Fxq "Current revision: $broken" /tmp/recovery-preview
grep -Fxq "Target revision: $release" /tmp/recovery-preview
"$maintenance" status > /tmp/after-preview
cmp /tmp/interrupted-status /tmp/after-preview
expect 'the unchanged database during recovery preview' 0 "$(activities)"
[[ ! -e "$backup" ]]
grep -Fxq 'TEST_ONLY=changed' .env.local

cp -a "$before_failure" /var/backups/runalyze/corrupt
truncate -s 10 /var/backups/runalyze/corrupt/database.sql.gz
reject restore /var/backups/runalyze/corrupt --confirm-restore
grep -Fq 'Backup checksums do not match.' /tmp/maintenance.log
expect 'the revision after a rejected backup' "$broken" "$(git rev-parse HEAD)"
expect 'the unchanged database after a rejected backup' 0 "$(activities)"
ln -s missing data/unsupported-link
reject restore "$before_failure" --confirm-restore
grep -Fq 'Expected regular files and directories in the backup.' /tmp/maintenance.log
expect 'the revision after an unusable safety backup' "$broken" "$(git rev-parse HEAD)"
expect 'the database after an unusable safety backup' 0 "$(activities)"
expect 'temporary directories after a rejected safety backup' '' "$(find . -maxdepth 1 -name '.restore.*')"
rm data/unsupported-link
reject resume
grep -Fq 'Cannot resume this installation.' /tmp/maintenance.log
"$maintenance" status > /tmp/retry-status
cmp /tmp/interrupted-status /tmp/retry-status
"$maintenance" restore "$before_failure" --confirm-restore
"$maintenance" status > /tmp/restored-status
cmp /tmp/updated-status /tmp/restored-status
expect 'the restored release' "$release" "$(git rev-parse HEAD)"
expect 'the removed schema change' '' "$(mariadb -N runalyze -e "SHOW TABLES LIKE 'lamp_partial'")"
expect 'the activities before the failure' 3 "$(activities)"
expect 'the recovered file' www-data "$(stat --format=%U "$backup")"
cmp /root/expected.env .env.local
cmp deploy/lamp/crontab /etc/cron.d/runalyze
console doctrine:migrations:up-to-date
expect 'the sign-in page after recovery' 200 "$(page --output /dev/null "$url/en/login")"

scheduled_backup() {
    "$maintenance" backup --keep "$1" > /tmp/rotation.log
    sed -n 's/^Scheduled backup: //p' /tmp/rotation.log
}

reject backup --keep 0
reject backup --keep -1
reject backup --keep 18446744073709551617
reject backup --keep 1 --unknown
first="$(scheduled_backup 2)"
second="$(scheduled_backup 2)"
[[ -f "$first/.scheduled" && -f "$second/.scheduled" ]]
"$maintenance" backup --keep 2 --dry-run > /tmp/preview
grep -Fxq "Would remove $first" /tmp/preview
[[ -d "$first" && -d "$second" ]]

ln -s missing data/unsupported-link
reject backup --keep 1
grep -Fq 'Expected regular files and directories in the backup.' /tmp/maintenance.log
rm data/unsupported-link
[[ -d "$first" && -d "$second" ]]

latest="$(scheduled_backup 2)"
[[ ! -e "$first" && -d "$second" && -f "$latest/.scheduled" ]]
[[ -f "$saved/SHA256SUMS" && -f "$before_failure/SHA256SUMS" ]]
"$maintenance" verify "$latest"
rm "$second/.scheduled"
touch "$latest/.keep"
protected="$(scheduled_backup 1)"
[[ -f "$second/SHA256SUMS" && -f "$latest/.keep" && -f "$protected/.scheduled" ]]
expect 'the activities after backup rotation' 3 "$(activities)"
expect 'the sign-in page after backup rotation' 200 "$(page --output /dev/null "$url/en/login")"
