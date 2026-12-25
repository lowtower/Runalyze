#!/usr/bin/env bash
# Runs inside the container of tests/shell/lamp-installation-test.sh and follows docs/lamp-installation.md.
set -euo pipefail

password=lamp-fixture-password
url=https://runalyze.example.org
fixtures=/source/tests/testfiles/fit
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
mkdir -p data/{backup-tool/{backup,import},cache,import,poster,sessions,views} \
    var/{cache,email,log,poster,queue,sessions,tmp}
chown -R www-data:www-data data var

install -m 640 -g www-data .env.dist .env.local
sed -i \
    -e "s|^APP_SECRET=.*|APP_SECRET=$(php -r 'echo bin2hex(random_bytes(32));')|" \
    -e "s|^DATABASE_PASSWORD=.*|DATABASE_PASSWORD=$password|" \
    .env.local

composer install --no-dev --no-scripts --optimize-autoloader --no-interaction --no-progress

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
    'referrer-policy: strict-origin-when-cross-origin' "content-security-policy: frame-ancestors 'self'" 'HTTP version: 2'; do
    expect "$line" "$line" "$(grep -iFx "$line" /tmp/headers)"
done
expect 'no limit for embedding shared activities' 0 "$(headers shared/unknown | grep -ic content-security-policy || true)"

page --output /tmp/login "$url/en/login" > /dev/null
token="$(sed -nE 's/.*name="_csrf_token"[^>]*value="([^"]*)".*/\1/p' /tmp/login)"
page --output /dev/null --data-urlencode _username=admin --data-urlencode "_password=$password" \
    --data-urlencode "_csrf_token=$token" "$url/en/login_check" > /dev/null
expect 'the dashboard after signing in' 200 "$(page --output /dev/null "$url/dashboard")"
page --output /dev/null --dump-header /tmp/admin-headers "$url/admin/system" > /dev/null
expect 'the stricter referrer policy of the administration' 'referrer-policy: no-referrer' \
    "$(tr -d '\r' < /tmp/admin-headers | grep -i '^referrer-policy')"

expect 'an import with a wrong password' 401 "$(api_status wrong Fenix-2.fit)"
expect 'an import' 200 "$(api_status "$password" Fenix-2.fit)"
expect 'the number of activities' 1 "$(mariadb --skip-column-names --batch runalyze --execute='SELECT COUNT(*) FROM runalyze_training')"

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
(
    # The daily job, without its schedule.
    command="$(sed -n 's/^15 3 \* \* \* www-data //p' /etc/cron.d/runalyze)"
    sudo -u www-data sh -c "$command"
)
