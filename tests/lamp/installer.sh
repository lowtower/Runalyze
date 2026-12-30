#!/usr/bin/env bash
# Runs on a separate Ubuntu host from the manual installation test.
set -euo pipefail

host=training.example.org
password='fixture password $1'
echo "127.0.0.1 $host" >> /etc/hosts
openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj "/CN=$host" \
    -addext "subjectAltName=DNS:$host" \
    -keyout /etc/ssl/private/runalyze.key -out /etc/ssl/certs/runalyze.pem 2>/dev/null

mkdir -p /var/www/runalyze
cp -R /source/. /var/www/runalyze
cd /var/www/runalyze
git init --quiet
git add --force .
git -c user.name=CI -c user.email=ci@example.org commit --quiet --message=Installation

install_runalyze() {
    deploy/lamp/install.sh <<EOF
$1
owner
owner@example.org
$password
$2
yes
EOF
}

refuse() {
    if install_runalyze "$1" "$2" > /tmp/installer.log 2>&1; then
        echo 'The installer should have stopped.' >&2
        exit 1
    fi
    grep -Fq "$3" /tmp/installer.log || { cat /tmp/installer.log >&2; exit 1; }
}

refuse 'invalid/host' "$password" 'Invalid host name'
refuse "$host" wrong 'Passwords do not match'
refuse wrong.example.org "$password" 'Certificate does not match'
[[ ! -e .env.local ]]

service mariadb start
mariadb -e 'CREATE DATABASE runalyze'
refuse "$host" "$password" 'Database or user already exists'
[[ ! -e .env.local ]]
mariadb -e 'DROP DATABASE runalyze'

deploy/lamp/install.sh > /tmp/installation 2>&1 <<EOF || { tail -n 25 /tmp/installation >&2; exit 1; }
$host
owner
owner@example.org
short
short
yes
owner
owner@example.org
$password
$password
EOF
grep -Fq 'Invalid administrator' /tmp/installation
if grep -Fq "$password" /tmp/installation; then
    echo 'The password appeared in the output.' >&2
    exit 1
fi
[[ "$(stat -c '%a %U %G' .env.local)" == '640 root www-data' ]]
grep -Fxq "MAIL_LOCALDOMAIN=https://$host" .env.local
grep -Fxq "SYMFONY_TRUSTED_HOSTS='^training\.example\.org$'" .env.local
grep -Fxq 'USER_CAN_REGISTER=false' .env.local
grep -Eq '^DATABASE_SERVER_VERSION=11\.8\.[0-9]+-MariaDB$' .env.local
for name in APP_SECRET DATABASE_PASSWORD; do
    grep -Eq "^$name=[a-f0-9]{64}$" .env.local
    if grep -Fq "$(sed -n "s/^$name=//p" .env.local)" /tmp/installation; then
        echo "$name appeared in the output." >&2
        exit 1
    fi
done
[[ "$(grep -E '^(APP_SECRET|DATABASE_PASSWORD)=' .env.local | cut -d= -f2 | sort -u | wc -l)" == 2 ]]
[[ -x /usr/local/bin/fit-decoder ]]
cmp deploy/lamp/crontab /etc/cron.d/runalyze
service cron status
sudo -u www-data php bin/console doctrine:migrations:up-to-date
sudo -u www-data php bin/console runalyze:system:status
sudo -u www-data php bin/console runalyze:cleanup --no-interaction
curl --silent --show-error --fail --cacert /etc/ssl/certs/runalyze.pem \
    --user "owner:$password" --form 'file1=@/source/tests/testfiles/fit/Fenix-2.fit' \
    "https://$host/api/import/activity" >/dev/null
[[ "$(mariadb -N runalyze -e 'SELECT COUNT(*) FROM runalyze_training')" == 1 ]]

sha256sum .env.local /etc/apache2/sites-available/runalyze.conf > /tmp/original
refuse "$host" "$password" '.env.local already exists'
sha256sum --check /tmp/original
[[ "$(mariadb -N runalyze -e 'SELECT COUNT(*) FROM runalyze_account')" == 1 ]]
[[ "$(mariadb -N runalyze -e 'SELECT COUNT(*) FROM runalyze_training')" == 1 ]]
[[ -z "$(find /run -maxdepth 1 -name 'runalyze-install.*' -print -quit)" ]]
