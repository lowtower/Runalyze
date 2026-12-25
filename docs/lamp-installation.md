# Installation on a LAMP server

RUNALYZE runs in production on Apache, PHP-FPM and MariaDB without Docker, Redis or a permanent worker process. A cron job creates backups and posters. CI installs RUNALYZE on Ubuntu 26.04 with the files from [`deploy/lamp`](../deploy/lamp) and the steps below (`tests/shell/lamp-installation-test.sh`).

The license of the combined application is unresolved. Read [#648](https://github.com/lowtower/Runalyze/pull/648) before you distribute it or run it for other people.

## Requirements

- PHP 8.5, preferably 8.5.14 or later, because earlier releases contain known bugs. Ubuntu 26.04 has 8.5.4 with backported security fixes. RUNALYZE runs with it, but `runalyze:install:check` shows a warning. Debian 13 has PHP 8.4. Both can get a newer version from another package source.
- MariaDB 11.8, the version in Ubuntu 26.04. CI and the development setup use it too. MySQL is untested.
- A host name with an HTTPS certificate. Browsers do not send the session cookie without HTTPS.
- Root access. The commands use `sudo` and the web server user `www-data`.

## Install

1. Install the packages:

   ```sh
   sudo apt install apache2 php8.5-fpm mariadb-server composer git unzip perl cron \
       php8.5-{bcmath,cli,curl,intl,mbstring,mysql,sqlite3,xml,zip} libsqlite3-mod-spatialite
   ```

2. Create the database with a password of your own:

   ```sh
   sudo mariadb <<'SQL'
   CREATE DATABASE runalyze CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER runalyze@127.0.0.1 IDENTIFIED BY 'your-password';
   GRANT ALL PRIVILEGES ON runalyze.* TO runalyze@127.0.0.1;
   SQL
   ```

3. Get the code. Only `data` and `var` belong to the web server:

   ```sh
   sudo git clone https://github.com/lowtower/Runalyze.git /var/www/runalyze
   cd /var/www/runalyze
   sudo mkdir -p data/{backup-tool/{backup,import},cache,import,poster,sessions,views} \
       var/{cache,email,log,poster,queue,sessions,tmp}
   sudo chown -R www-data:www-data data var
   ```

4. Create the configuration and fill in the empty values. `.env` lists all other settings, such as keys for weather and map services:

   ```sh
   sudo install -m 640 -g www-data .env.dist .env.local
   sudoedit .env.local
   ```

5. Install the PHP libraries. Do not use `--classmap-authoritative`, because the autoloader does not list the classes in `inc/core`:

   ```sh
   sudo composer install --no-dev --no-scripts --optimize-autoloader
   ```

6. Set up the database and the first administrator:

   ```sh
   sudo -u www-data php bin/console cache:clear
   sudo -u www-data php bin/console runalyze:install:check
   sudo -u www-data php bin/console runalyze:install:database --prepare-admin
   sudo -u www-data php bin/console messenger:setup-transports
   sudo install -m 600 -o www-data /dev/null /run/runalyze-password
   sudoedit /run/runalyze-password
   sudo -u www-data php bin/console runalyze:install:admin \
       --username=admin --email=admin@example.org --password-file=/run/runalyze-password
   sudo rm /run/runalyze-password
   ```

7. Enable the PHP settings and the cron jobs:

   ```sh
   sudo cp deploy/lamp/runalyze.ini /etc/php/8.5/mods-available/runalyze.ini
   sudo phpenmod runalyze
   sudo systemctl restart php8.5-fpm
   sudo cp deploy/lamp/crontab /etc/cron.d/runalyze
   ```

8. Copy the virtual host and enter your host name and certificate:

   ```sh
   sudo cp deploy/lamp/apache.conf /etc/apache2/sites-available/runalyze.conf
   sudoedit /etc/apache2/sites-available/runalyze.conf
   sudo a2enmod headers http2 proxy_fcgi rewrite setenvif ssl
   sudo a2enconf php8.5-fpm
   sudo a2ensite runalyze
   sudo systemctl restart apache2
   ```

9. Sign in, import an activity and request a backup under **Tools**. The backup is ready after about one minute.

Do not install `libapache2-mod-php8.5`. It runs PHP inside the web server, which makes security holes in PHP easier to exploit and rules out HTTP/2.

## Reverse proxy

If another server terminates HTTPS, add these lines to `.env.local` and use the address from which the proxy connects:

```dotenv
SYMFONY_TRUSTED_PROXIES=192.0.2.10
SYMFONY_TRUSTED_HEADERS=x-forwarded-for,x-forwarded-proto,x-forwarded-port
```

## Posters

The poster tool stays hidden until its programs are installed:

```sh
sudo apt install python3-venv librsvg2-bin
sudo python3 -m venv /opt/venv
sudo /opt/venv/bin/pip install --no-deps -r docker/python/poster.lock vendor/runalyze/gpxtrackposter/.
```

`PYTHON3_PATH` and `RSVG_PATH` in `.env.local` change the paths.

## Background jobs

The first cron job handles the `backup` and `poster` queues every minute. Check them with:

```sh
sudo -u www-data php bin/console messenger:stats
sudo -u www-data php bin/console messenger:failed:show
```

Administrators can also retry or remove failed jobs under *Administration > System > Failed background jobs*.

The same *System* page shows pending database migrations and directories that the web server cannot write to. It can also send a test mail to the administrator.

Always run the console as `www-data`. Files that belong to another user in `var` can stop the application.

The limits for registrations, password recovery, backups and posters are stored in `var`. They and the sessions in `data/sessions` are local files, so an installation cannot be spread over several web servers.

## Back up

Save these three parts together:

- the database: `sudo mariadb-dump --single-transaction runalyze > runalyze.sql`
- the directory `data`
- the file `.env.local`

`APP_SECRET` in `.env.local` encrypts the secrets of [two-factor authentication](two-factor-authentication.md#storage-and-app_secret) and signs queued messages. Keep it when you restore or move an installation.

## Update

1. Move `/etc/cron.d/runalyze` out of `/etc/cron.d`, set `MAINTENANCE=true` in `.env.local` and create a backup.
2. Update the code and the database:

   ```sh
   cd /var/www/runalyze
   sudo git pull --ff-only
   sudo composer install --no-dev --no-scripts --optimize-autoloader
   sudo -u www-data php bin/console cache:clear
   sudo -u www-data php bin/console doctrine:migrations:migrate
   sudo -u www-data php bin/console messenger:setup-transports
   ```

3. Remove `MAINTENANCE=true` and move the cron file back. If `deploy/lamp/crontab` has changed, install the new version instead: `sudo cp deploy/lamp/crontab /etc/cron.d/runalyze`.

MariaDB cannot roll back schema changes, and some migrations are irreversible. If one fails, restore the backup from step 1. `--dry-run` is no safe trial, because the data migrations of 2016 and 2017 write to the database even then.

## Administrators

Give an existing, activated account administrator rights with:

```sh
sudo -u www-data php bin/console runalyze:admin:promote username
```
