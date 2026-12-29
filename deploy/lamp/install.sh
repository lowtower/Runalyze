#!/usr/bin/env bash
# Fresh installations only. See docs/lamp-installation.md.
set +x
set -euo pipefail

fail() {
    echo "$1" >&2
    exit 1
}

console() {
    sudo -u www-data php bin/console --no-interaction "$@" </dev/null
}

check_checkout() {
    [[ $EUID == 0 ]] || fail 'Run the installer with sudo.'
    cd "$(dirname "$0")/../.."
    [[ "$(pwd -P)" == /var/www/runalyze ]] || fail 'Clone the release into /var/www/runalyze.'
    exec 9< /var/www/runalyze
    flock -n 9 || fail 'Another installer is running.'
    source /etc/os-release
    [[ "$ID" == ubuntu && "$VERSION_ID" == 26.04 ]] || fail 'This installer requires Ubuntu 26.04.'
    [[ "$(dpkg --print-architecture)" == amd64 ]] || fail 'This installer requires amd64.'

    local path
    for path in .env.local .env.local.php /etc/cron.d/runalyze /usr/local/bin/fit-decoder \
        /etc/php/8.5/mods-available/runalyze.ini /etc/apache2/sites-{available,enabled}/runalyze.conf; do
        [[ ! -e "$path" && ! -L "$path" ]] || fail "$path already exists. Use the manual guide."
    done
    [[ "$(stat -c %u .)" == 0 && -d .git ]] || fail 'Use a fresh checkout owned by root.'
    local changes
    changes=$(git status --porcelain --ignored --untracked-files=normal)
    [[ -z "$changes" ]] || fail 'The checkout contains changes or local files. Use the manual guide.'
}

read_admin() {
    IFS= read -r -p 'Administrator username: ' username
    IFS= read -r -p 'Administrator email: ' email
    local confirmation
    IFS= read -rs -p 'Administrator password (at least 8 characters, at most 72 bytes): ' password
    echo
    IFS= read -rs -p 'Repeat password: ' confirmation
    echo
    [[ "$password" == "$confirmation" ]] || fail 'Passwords do not match.'
}

read_settings() {
    IFS= read -r -p 'Host name (without https://): ' host
    local label='[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?'
    [[ ${#host} -le 253 && "$host" =~ ^$label(\.$label)+$ ]] || fail 'Invalid host name. Use lowercase DNS labels.'
    read_admin
    local confirmation
    echo "Install packages, create the runalyze database and user, and configure Apache, PHP-FPM and cron for $host."
    IFS= read -r -p 'Type yes to continue: ' confirmation
    [[ "$confirmation" == yes ]] || fail 'Installation cancelled.'
}

check_certificate() {
    local cert=/etc/ssl/certs/runalyze.pem key=/etc/ssl/private/runalyze.key
    [[ -s "$cert" && -s "$key" ]] || fail "Provide $cert and $key before installation."
    openssl verify -partial_chain -trusted "$cert" -verify_hostname "$host" "$cert" \
        || fail 'Certificate does not match the host or has expired.'
    local public_key
    public_key=$(openssl x509 -in "$cert" -noout -pubkey)
    [[ "$public_key" == "$(openssl pkey -in "$key" -passin pass: -pubout)" ]] \
        || fail 'The certificate and private key do not match.'
}

install_packages() {
    export DEBIAN_FRONTEND=noninteractive
    apt-get update
    apt-get install -y --no-install-recommends apache2 php8.5-fpm mariadb-server composer git unzip golang-go cron \
        php8.5-{bcmath,cli,curl,intl,mbstring,mysql,sqlite3,xml,zip} libsqlite3-mod-spatialite ca-certificates curl
    service mariadb start
}

check_database() {
    local existing
    existing=$(mariadb --batch --skip-column-names <<'SQL'
SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'runalyze';
SELECT User FROM mysql.user WHERE User = 'runalyze';
SQL
    )
    [[ -z "$existing" ]] || fail 'Database or user already exists. Use the manual guide.'
    db_version=$(mariadb --batch --skip-column-names -e 'SELECT VERSION()')
    [[ "$db_version" =~ ^(11\.8\.[0-9]+)-MariaDB ]] || fail 'Expected MariaDB 11.8.'
    db_version="${BASH_REMATCH[1]}-MariaDB"
}

write_configuration() {
    local line secret escaped_host key
    secret=$(openssl rand -hex 32)
    db_password=$(openssl rand -hex 32)
    escaped_host=${host//./\\.}
    for key in APP_SECRET DATABASE_PASSWORD DATABASE_SERVER_VERSION MAIL_LOCALDOMAIN MAIL_SENDER SYMFONY_TRUSTED_HOSTS; do
        [[ "$(grep -cx "$key=.*" .env.dist)" == 1 ]] || fail "$key must appear exactly once in .env.dist."
    done
    while IFS= read -r line; do
        case "$line" in
            APP_SECRET=*) line="APP_SECRET=$secret" ;;
            DATABASE_PASSWORD=*) line="DATABASE_PASSWORD=$db_password" ;;
            DATABASE_SERVER_VERSION=*) line="DATABASE_SERVER_VERSION=$db_version" ;;
            MAIL_LOCALDOMAIN=*) line="MAIL_LOCALDOMAIN=https://$host" ;;
            MAIL_SENDER=*) line="MAIL_SENDER=runalyze@$host" ;;
            SYMFONY_TRUSTED_HOSTS=*) line="SYMFONY_TRUSTED_HOSTS='^${escaped_host}$'" ;;
        esac
        printf '%s\n' "$line"
    done < .env.dist > "$tmp/config"
    install -m 640 -g www-data "$tmp/config" .env.local
    rm "$tmp/config"
}

install_application() {
    composer install --no-dev --no-scripts --optimize-autoloader --no-interaction --no-progress </dev/null
    mkdir -p data/{backup-tool/{backup,import},cache,import,poster,sessions,views} \
        var/{cache,email,log,poster,queue,sessions,tmp}
    chown -R www-data:www-data data var
    write_configuration

    local -a admin
    local status
    console cache:clear
    install -m 640 -g www-data /dev/null "$tmp/password"
    while true; do
        printf '%s\n' "$password" > "$tmp/password"
        unset password
        admin=(runalyze:install:admin "--username=$username" "--email=$email" "--password-file=$tmp/password")
        status=0
        console "${admin[@]}" --validate-only || status=$?
        # Symfony returns INVALID (2) for credential errors.
        if [[ $status == 2 ]]; then
            echo 'Check the administrator details and try again.' >&2
            read_admin
        elif [[ $status != 0 ]]; then
            fail 'Administrator validation failed.'
        else
            break
        fi
    done
    env GOBIN=/usr/local/bin CGO_ENABLED=0 go install -C tools/fit-decoder -trimpath .
    if ! mariadb 2>"$tmp/database-error" <<SQL
CREATE DATABASE runalyze CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER runalyze@127.0.0.1 IDENTIFIED BY '$db_password';
GRANT ALL PRIVILEGES ON runalyze.* TO runalyze@127.0.0.1;
SQL
    then
        cat "$tmp/database-error" >&2
        fail 'Could not create the database and user. Check the MariaDB configuration.'
    fi
    unset db_password
    console runalyze:install:check
    console runalyze:install:database --prepare-admin
    console messenger:setup-transports
    console "${admin[@]}"
    rm "$tmp/password"
}

enable_services() {
    install -m 644 deploy/lamp/runalyze.ini /etc/php/8.5/mods-available/runalyze.ini
    phpenmod runalyze
    service php8.5-fpm restart 9<&-
    sed "s/runalyze\\.example\\.org/$host/g" deploy/lamp/apache.conf > /etc/apache2/sites-available/runalyze.conf
    a2enmod --quiet headers http2 proxy_fcgi rewrite setenvif ssl
    a2enconf --quiet php8.5-fpm
    a2ensite --quiet runalyze
    if ! apache2ctl configtest; then
        a2dissite --quiet runalyze
        fail 'Apache rejected the configuration. The new site has been disabled.'
    fi
    service apache2 restart 9<&-
    install -m 644 deploy/lamp/crontab /etc/cron.d/runalyze
    service cron start 9<&-
}

check_checkout
read_settings
check_certificate
tmp=$(mktemp -d /run/runalyze-install.XXXXXXXX)
trap 'rm -rf -- "$tmp"' EXIT
chgrp www-data "$tmp"
chmod 710 "$tmp"
install_packages </dev/null 9<&-
check_database
install_application
enable_services
echo "Sign in at https://$host/ with your administrator account."
