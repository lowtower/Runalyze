# Installation on a LAMP server

RUNALYZE runs in production on Apache, PHP-FPM and MariaDB without Docker, Redis or a permanent worker process. A cron job creates backups and posters. CI installs RUNALYZE on Ubuntu 26.04 with the files from [`deploy/lamp`](../deploy/lamp) and the steps below (`tests/shell/lamp-installation-test.sh`).

The license of the combined application is unresolved. Read [LICENSING.md](../LICENSING.md#distributing-or-hosting-the-application) before you distribute it or run it for other people.

## Choose a release

Use the exact tag or full commit ID of a stable 5.0 release on `main`. Check [the release roadmap](https://github.com/lowtower/Runalyze/issues/448) for the first release. Until it is available, keep v4.3 in production and use the [development setup](https://github.com/lowtower/Runalyze/wiki/Development) for testing.

Replace `RELEASE_TAG_OR_COMMIT` in the commands below with the published value. Use the instructions and changelog from that revision. Run the steps in the same shell and stop if a command fails. Git calls the checkout of a specific revision a detached HEAD.

## Requirements

- PHP 8.5, preferably 8.5.14 or later, because earlier releases contain known bugs. Ubuntu 26.04 has 8.5.4 with backported security fixes. RUNALYZE runs with it, but `runalyze:install:check` shows a warning. Debian 13 has PHP 8.4. Both can get a newer version from another package source.
- MariaDB 11.8, the version in Ubuntu 26.04. CI and the development setup use it too. MySQL is untested.
- A host name with an HTTPS certificate. Browsers do not send the session cookie without HTTPS.
- Root access. The commands use `sudo` and the web server user `www-data`.

## Automated installation

Use this installer only on a fresh, dedicated Ubuntu 26.04 server (amd64). For an existing installation use [Update](#update) or [Upgrade from v4.3](https://github.com/lowtower/Runalyze/wiki/Upgrade-from-v4.3). The [manual steps](#install) cover other layouts.

1. Point the host name at the server. Provide the HTTPS certificate chain at `/etc/ssl/certs/runalyze.pem` and the matching unencrypted private key at `/etc/ssl/private/runalyze.key`. Keep the private key readable only by root. The installer checks the host name and key. You manage certificate issuance and renewal.
2. Use a reviewed release. Replace `RELEASE_TAG` with its published tag. Until the first stable 5.0 release is available, use an isolated test server only. Stop if any command fails.

   ```sh
   sudo apt-get update
   sudo apt-get install -y git openssl ca-certificates
   sudo git clone --branch RELEASE_TAG https://github.com/lowtower/Runalyze.git /var/www/runalyze
   cd /var/www/runalyze
   sudo ./deploy/lamp/install.sh
   ```

3. Enter the host name in lowercase, the administrator username, email and password. Confirm with `yes`. The installer installs system packages, builds the FIT decoder and creates a local MariaDB database and user named `runalyze`. It generates separate application and database secrets in `.env.local`, sets up the first administrator and configures Apache, PHP-FPM and cron. It restarts PHP-FPM and Apache.
4. Sign in at the printed address, import an activity and check a backup under **Tools**. Make a [full backup](#back-up) before relying on the installation. Registration and email delivery are off by default. [Weather and map services](https://github.com/lowtower/Runalyze/wiki/Configuration) are optional.

The installer stops if it finds an existing database or user named `runalyze`, local changes or Runalyze configuration files. A failure can leave installed packages, files or a partially initialized database. Keep the error message and `.env.local` private. Inspect the failed step and continue manually after correcting it. Never delete existing data or secrets to bypass a check.

## Install

1. Install the packages:

   ```sh
   sudo apt install apache2 php8.5-fpm mariadb-server composer git unzip golang-go cron \
       php8.5-{bcmath,cli,curl,intl,mbstring,mysql,sqlite3,xml,zip} python3
   ```

2. Create the database with a password of your own:

   ```sh
   sudo mariadb <<'SQL'
   CREATE DATABASE runalyze CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER runalyze@127.0.0.1 IDENTIFIED BY 'your-password';
   GRANT ALL PRIVILEGES ON runalyze.* TO runalyze@127.0.0.1;
   SQL
   ```

3. Check out the [selected release](#choose-a-release). Stop unless Git reports the selected revision. Only `data` and `var` belong to the web server:

   ```sh
   release='RELEASE_TAG_OR_COMMIT'
   sudo git clone --branch main --no-checkout https://github.com/lowtower/Runalyze.git /var/www/runalyze
   cd /var/www/runalyze
   sudo git merge-base --is-ancestor "$release" origin/main &&
       sudo git switch --detach "$release" &&
       sudo git log -1 --oneline
   sudo php bin/prepare-runtime-directories.php
   sudo chown -R www-data:www-data data var
   ```

4. Create the configuration, fill in the empty values and replace `runalyze.example.org` with your host name, also in `SYMFONY_TRUSTED_HOSTS`. `.env` lists all other settings, such as keys for weather and map services:

   ```sh
   sudo install -m 640 -g www-data .env.dist .env.local
   sudoedit .env.local
   ```

5. Install the PHP libraries and build the FIT decoder with Go.

   ```sh
   sudo composer install --no-dev --no-scripts --optimize-autoloader
   sudo php bin/download-data.php timezone
   sudo php bin/download-data.php places
   sudo env GOBIN=/usr/local/bin CGO_ENABLED=0 go install -C tools/fit-decoder -trimpath .
   ```

   If you set a custom `FIT_DECODER_PATH`, install the built executable at that path.

6. Set up the database and the first administrator:

   ```sh
   sudo -u www-data php bin/console cache:clear
   sudo -u www-data php bin/console runalyze:install --dry-run --skip=filesystem
   sudo install -m 600 -o www-data /dev/null /run/runalyze-password
   sudoedit /run/runalyze-password
   sudo -u www-data php bin/console runalyze:install --no-interaction --skip=filesystem \
       --username=admin --email=admin@example.org --password-file=/run/runalyze-password
   sudo rm /run/runalyze-password
   ```

   The preview lists the steps without importing the schema, setting up Messenger, creating an administrator or copying a file. The installation checks the requirements and prepares the schema, Messenger transports and the first administrator. LAMP uses the Apache virtual host instead of copying `.htaccess`.

   Alternatively, run `sudo -u www-data php bin/console runalyze:install --skip=filesystem` in a terminal to enter the credentials interactively. The password prompt hides input and asks for confirmation.

   The check stops if a table or view uses the configured prefix or a required directory is missing or unwritable. Fix the listed directories before retrying. An earlier PHP 8.5 patch produces a warning. A missing optional API key does not prevent setup.

   Exit code `0` means the selected steps completed or the preview succeeded, `1` means setup failed, and `2` means the options or credentials were invalid. If schema preparation finished but creation of the first administrator failed, the account and its default data are rolled back and setup remains pending. Check the database connection, permissions and schema, then retry with valid credentials in a new console process. A pending setup resumes without importing the schema again. If the requirements cannot inspect the database, correct the connection or permissions before retrying. If the schema import did not finish, setup refuses to overwrite the tables. Inspect the error and the incomplete schema before continuing. Never use `--skip=check` to bypass an existing schema or delete tables to retry on an installation with data.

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

If another server terminates HTTPS, it has to pass on the original host name and to connect to port 443 of this server, because port 80 only redirects to HTTPS. Add these lines to `.env.local` and use the address from which the proxy connects:

```dotenv
SYMFONY_TRUSTED_PROXIES=192.0.2.10
SYMFONY_TRUSTED_HEADERS=x-forwarded-for,x-forwarded-proto,x-forwarded-port
```

## Posters

The poster tool stays hidden until its programs are installed:

```sh
sudo apt install python3-venv librsvg2-bin
sudo python3 -m venv /opt/venv
sudo /opt/venv/bin/python3 -m pip install --no-cache-dir --no-deps --require-hashes \
    --only-binary=:all: --force-reinstall -r deploy/docker/python/poster-bootstrap.lock
sudo /opt/venv/bin/python3 -m pip install --no-cache-dir --no-deps --require-hashes \
    --prefer-binary --no-build-isolation --check-build-dependencies -r deploy/docker/python/poster.lock
sudo /opt/venv/bin/python3 -m pip install --no-cache-dir --no-deps --no-index \
    --no-build-isolation --check-build-dependencies -r deploy/docker/python/poster-sources.lock vendor/runalyze/gpxtrackposter/.
sudo /opt/venv/bin/python3 -m pip uninstall -y setuptools wheel packaging
sudo /opt/venv/bin/python3 -m pip check
```

The PyPI locks require SHA-256 verification of the archives for CPython 3.13
(Debian 13) and 3.14 (Ubuntu 26.04) on Linux amd64 and arm64. The
`timezonefinder` source archive is also pinned: the package publishes no
ARM64 wheel for this version and can fall back to its Python implementation
if the optional C extension cannot be compiled. The installation uses pinned
build tools instead of downloading build dependencies in isolated environments.
It removes the build-only tools afterwards. CFFI and pycparser remain installed
for runtime use.
`poster-sources.lock` pins the py-staticmaps fork to a Git commit;
GpxTrackPoster is installed from the source pinned in `composer.lock`.
For an existing poster environment, create a fresh virtual environment at an
unused path and run the same commands with that environment's Python.
Update `PYTHON3_PATH`
after verifying the new environment so that old, unused packages are not
retained. The tile cache is rebuilt on demand; existing activity data and
posters are not changed.

`PYTHON3_PATH` and `RSVG_PATH` in `.env.local` change the paths.

## TomTom files

The import of `*.ttbin` files from TomTom watches needs the program `ttbincnv`:

```sh
sudo apt install gcc libc6-dev libcurl4-openssl-dev libprotobuf-c-dev libusb-1.0-0-dev
sudo tools/ttbincnv/build.sh /usr/local/bin/ttbincnv
sudo install -Dm 644 tools/ttbincnv/LICENSE-ttwatch.txt /usr/local/share/doc/runalyze/ttbincnv/LICENSE-ttwatch.txt
```

`TTBIN_PATH` in `.env.local` changes the path. Build the program again after an upgrade of the operating system, or when `tools/ttbincnv/build.sh` has changed. Other files can be imported without it. The program links against the system libraries; keep their package copyright files. Use `ldd /usr/local/bin/ttbincnv` and `dpkg-query -W libc6 libcurl4t64 libprotobuf-c1` to identify the installed versions.

## Check the installation

Run the check as the web server user so that it sees the same directory permissions as the application.

```sh
sudo -u www-data php bin/console runalyze:system:status
sudo -u www-data php bin/console runalyze:system:status --format=json
```

The check reads the same data as *Administration > System*, which does not show the timezone and place indexes. It reports the application and PHP versions, environment, database connection, pending migrations, failed jobs, directory permissions, the [timezone index](../tools/timezone/README.md), the place index, registration and host restrictions. It does not run migrations, retry jobs or contact optional providers. [Weather and map keys](https://github.com/lowtower/Runalyze/wiki/Configuration#optional-services-and-api-keys) are optional.

| Exit code | Meaning |
| --- | --- |
| `0` | The database is reachable, no migrations or failed jobs need attention, the required directories are writable and the timezone index is current. |
| `1` | A check is unavailable, a count is positive, a directory is missing or unwritable, or the timezone index is missing or outdated. |
| `2` | The requested format is invalid. Use `text` or `json`. |

For monitoring, read the JSON output even when the command exits with `1`. A count of `0` means the check succeeded and found no entries. An unavailable count appears as `null` in JSON and `unavailable` in text. The place index, registration and host restrictions are informational. Without the place index, imported activities without a title get the name of the sport.

## Background jobs

The first cron job handles the `backup` and `poster` queues every minute. Check them with:

```sh
sudo -u www-data php bin/console messenger:stats
sudo -u www-data php bin/console messenger:failed:show
```

Administrators can also retry or remove failed jobs under *Administration > System > Failed background jobs*.

The same *System* page shows pending database migrations and directories that the web server cannot write to. It can also send a test mail to the administrator.

The second cron job runs every night using `runalyze:cleanup`. It runs each cleanup even if another fails and returns a failure exit code if any job fails. It deletes user backups and posters after five days, and uploads that were not imported and registrations that were not activated after seven days. `BACKUP_STORAGE_PERIOD` and `POSTER_STORAGE_PERIOD` in `.env.local` change the first two periods.

The third cron job downloads the current list of disposable email domains every Monday. It stores the list in `var/email`, where it takes precedence over the list of the release and does not change the Git checkout. If the download fails, the previous list stays in use. To update the list immediately, run:

```sh
sudo -u www-data php bin/download-data.php server-disposable-domains
```

Always run the console as `www-data`. Files that belong to another user in `var` can stop the application.

The limits for registrations, password recovery, backups and posters are stored in `var`. They and the sessions in `data/sessions` are local files, so an installation cannot be spread over several web servers.

## Logs

RUNALYZE writes its errors to `var/log/symfony-<date>.log` and to the system log. The other files in `var/log` cover the job queues, console commands, weather and map services, and activity uploads. All of them are deleted after seven days. Apache writes to `/var/log/apache2/runalyze_error.log`.

## Back up

The default backup saves the database, `data`, `.env.local` and the Git revision. It leaves out the timezone index, the place index and downloaded terrain tiles, because the application can create them again. If you set `TERRAIN_TILES_DOWNLOAD=false`, it includes your terrain tiles. It prints the new backup directory. To restore the code you need access to that revision in Git.

```sh
sudo /var/www/runalyze/deploy/lamp/backup.sh /var/backups/runalyze
```

Before an update, we recommend including the committed source so you can recover it even if Git can no longer supply the revision.

```sh
sudo /var/www/runalyze/deploy/lamp/backup.sh --include-source /var/backups/runalyze
```

The optional `source.tar.gz` contains the files exported by `git archive` at the recorded commit. It excludes Git history, local changes and installed dependencies. Save local customizations separately. A directory ending in `.incomplete` is never ready to restore.

Only root can read the backups, because they contain secrets and health data. Copy them to another machine, and delete old ones yourself. For a daily backup, add this line to the crontab of root (`sudo crontab -e`):

```crontab
45 2 * * * /var/www/runalyze/deploy/lamp/backup.sh /var/backups/runalyze > /dev/null
```

`APP_SECRET` in `.env.local` encrypts the secrets of [two-factor authentication](two-factor-authentication.md#storage-and-app_secret) and signs queued messages. Keep it when you restore or move an installation.

The backups that users create under **Tools** only contain their own account and do not replace this one.

### Check a backup

Use the actual backup directory. Run these commands in Bash and keep the same shell for the restore.

```sh
backup=/var/backups/runalyze/2026-12-25-024500
sudo sh -ec '
    cd "$1"
    test -s revision
    sha256sum --check SHA256SUMS
    gzip -t database.sql.gz
    tar -tzf files.tar.gz >/dev/null
    if [ -f source.tar.gz ]; then
        grep -q "  source[.]tar[.]gz$" SHA256SUMS
        tar -tzf source.tar.gz >/dev/null
    fi
    echo "Backup checked"
' sh "$backup"
```

Continue only after `Backup checked`. If you used `--include-source`, also look for `source.tar.gz: OK`. A missing archive listed in `SHA256SUMS` fails verification. For backups created before the script generated `SHA256SUMS`, check the compressed files and verify the revision against an independent copy. Never skip a failed check. Checksums detect damage but cannot prove the origin of a backup. Test restoration on a separate server.

## Restore

These steps replace the database and all files in `data`. On a new server, prepare the packages, database, checkout and host configuration as in steps 1 to 5, 7 and 8 of the installation. Use the database password from the saved `.env.local`. Keep the server isolated from traffic and the system cron service stopped until the restore is complete.

1. [Check the backup](#check-a-backup) first. Stop Apache and pause the schedule. After a failed update the schedule is already in `/root/runalyze.cron`. Leave it there. If both files exist or neither exists, check the host configuration before proceeding.

   ```sh
   cd /var/www/runalyze &&
   sudo systemctl stop apache2 &&
   sudo sh -ec '
       active=$1
       paused=$2
       if [ -f "$active" ] && [ ! -e "$paused" ]; then
           mv -n "$active" "$paused"
       fi
       test ! -e "$active" && test -f "$paused" || exit 1
   ' sh /etc/cron.d/runalyze /root/runalyze.cron &&
   sudo -u www-data flock var/worker.lock true &&
   echo "Jobs paused"
   ```

2. Continue only after `Jobs paused`. Use the verified `backup` path from the check above. Restore the code and dependencies **before** replacing the database.

   ```sh
   revision=$(sudo cat "${backup:?Set the verified backup directory}/revision") &&
   sudo git switch --detach "$revision" &&
   test "$(sudo git rev-parse HEAD)" = "$revision" &&
   sudo composer install --no-dev --no-scripts --optimize-autoloader &&
   echo "Code restored"
   ```

   If Git cannot supply the revision and the backup has no verified source archive, stop before replacing the database. Obtain the exact revision first. If you have the archive, you can recover without Git by extracting `source.tar.gz` into a **new, empty** application directory. Keep the old checkout separate. Prepare the runtime directories and ownership as in installation step 3 and install the PHP dependencies from `composer.lock`. The archive has no `.git` directory. Restore a matching Git checkout before using Git updates or the backup script again.

   After `Code restored` or successful emergency recovery, check the target database name and run this block in Bash from the restored application directory. On any failure keep Apache and the jobs stopped. Repeat the import from an empty database after correcting the cause.

   ```bash
   (
       set -eo pipefail
       sudo gzip -t "${backup:?Set the verified backup directory}/database.sql.gz"
       sudo tar -tzf "$backup/files.tar.gz" >/dev/null
       sudo mariadb --execute='DROP DATABASE runalyze; CREATE DATABASE runalyze CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
       sudo gzip -dc "$backup/database.sql.gz" | sudo mariadb runalyze
       sudo rm -r data
       sudo tar --extract --gzip --preserve-permissions --file="$backup/files.tar.gz"
       if [ -f tools/timezone/build.py ]; then
           sudo php bin/download-data.php timezone
       fi
       if [ -f src/Services/Import/PlaceLookup.php ]; then
           sudo php bin/download-data.php places
       fi
   )
   ```

   The last commands download the timezone data from GitHub and the place data from GeoNames, because the backup does not contain these indexes. If only these steps fail, the restored data is complete. Repeat `sudo php bin/download-data.php timezone` and `sudo php bin/download-data.php places` later.

3. Rebuild the FIT decoder from the restored revision. The backup does not include the executable in `/usr/local/bin`. Skip this command only if the restored older revision has no `tools/fit-decoder` directory or still supports and is configured to use its Perl reader.

   ```sh
   sudo env GOBIN=/usr/local/bin CGO_ENABLED=0 go install -C tools/fit-decoder -trimpath .
   ```

   If you use a custom `FIT_DECODER_PATH`, install the rebuilt executable at that path.

4. If the backup was created during an update, remove `MAINTENANCE=true` from `.env.local`. Clear the cache, install the cron file of the restored revision and start Apache. The paused file can belong to a newer revision, whose commands the restored code does not know.

   ```sh
   sudo -u www-data php bin/console cache:clear &&
   sudo cp deploy/lamp/crontab /etc/cron.d/runalyze &&
   sudo rm /root/runalyze.cron &&
   sudo systemctl start apache2
   ```

On a new server, start the cron service with `sudo systemctl start cron`. All users have to sign in again. When testing a restore on a separate server, import a sample FIT file to check the decoder. Keep the saved revision checked out until the [next update](#update).

## Update

[Choose the target release](#choose-a-release) before you start maintenance. Check that the release is on `main` and includes the installed revision. Continue only if the checks print `Release history checked`.

```sh
cd /var/www/runalyze
release='RELEASE_TAG_OR_COMMIT'
sudo git fetch origin --tags
previous=$(sudo git rev-parse HEAD)
sudo git merge-base --is-ancestor "$release" origin/main &&
    sudo git merge-base --is-ancestor "$previous" "$release" &&
    echo "Release history checked"
```

If `deploy/lamp/backup.sh` is missing or predates `--include-source`, get the script from the selected release before step 1.

```sh
sudo git checkout "$release" -- deploy/lamp/backup.sh
```

1. Set `MAINTENANCE=true` in `.env.local`. Stop the cron jobs, wait for a running job and create a backup. The example includes the recommended source archive.

   ```sh
   cd /var/www/runalyze &&
   sudo mv -n /etc/cron.d/runalyze /root/runalyze.cron &&
   sudo test ! -e /etc/cron.d/runalyze &&
   sudo -u www-data flock var/worker.lock true &&
   sudo deploy/lamp/backup.sh --include-source /var/backups/runalyze
   ```

   Record the printed backup directory and [verify it](#check-a-backup) before continuing. If the backup fails, remain on the existing revision.

2. Switch to the release and install the dependencies. Install Python 3.11 or later (`sudo apt install python3`) for the [timezone index](../tools/timezone/README.md). The application uses PHP SQLite3 with R*Tree support. It no longer loads SpatiaLite.

   ```sh
   sudo git switch --detach "$release" &&
   sudo composer install --no-dev --no-scripts --optimize-autoloader &&
   sudo php bin/download-data.php timezone &&
   sudo php bin/download-data.php places
   ```

   Install `golang-go` if needed and rebuild the FIT decoder. Install the executable at your configured path if it differs from the default. If you previously used the Perl reader, remove `PERL_PATH` and the empty `FIT_DECODER_PATH` from `.env.local`. An empty path now uses `/usr/local/bin/fit-decoder`.

   ```sh
   sudo env GOBIN=/usr/local/bin CGO_ENABLED=0 go install -C tools/fit-decoder -trimpath .
   ```

   Clear the cache, preview the update and run it only after a successful preview.

   ```sh
   sudo -u www-data php bin/console cache:clear &&
   sudo -u www-data php bin/console runalyze:update --dry-run &&
   sudo -u www-data php bin/console runalyze:update
   ```

3. Look for changes that belong into your own configuration, such as new settings or headers:

   ```sh
   sudo git diff "$previous" HEAD -- deploy/lamp .env .env.dist
   ```

4. Remove `MAINTENANCE=true` and start the cron jobs with the current version of the file:

   ```sh
   sudo cp deploy/lamp/crontab /etc/cron.d/runalyze &&
   sudo rm /root/runalyze.cron
   ```

5. Run the database cleanup tasks which [Updating](wiki/Updating.md) lists for the changes between the two revisions. Without them, new statistics stay empty for existing activities.

`ttbincnv` is no longer part of the repository. To keep importing `*.ttbin` files, build it as described under [TomTom files](#tomtom-files) and remove an old `TTBIN_PATH` from `.env.local`.

The application update command asks for confirmation of the backup and maintenance steps in an interactive terminal. For a scripted application update, use `--no-interaction` only after the same preparation. The command runs Doctrine Migrations and then sets up Messenger transports. It returns a nonzero exit code if either step fails, the operator cancels, or another application update is running. The preview uses the migration status and list commands and does not execute migrations or set up transports. The database update under *Administration > System* uses the same application update service. Neither entry point replaces the backup or the host maintenance steps.

MariaDB cannot roll back schema changes, and some migrations are irreversible. If an update fails, keep maintenance mode and the cron jobs stopped. Inspect the error and retain the verified backup from step 1. [Restore](#restore) the backup before retrying a failed migration. Do not use `doctrine:migrations:migrate --dry-run` as a trial, because the data migrations of 2016 and 2017 write to the database even then.

## Administrators

Give an existing, activated account administrator rights with:

```sh
sudo -u www-data php bin/console runalyze:admin:promote username
```

The command requires an enabled account and makes no further change if the account is already an administrator. The server operator does not need a browser session. The access audit records a successful role change under *System* instead of the name of an acting administrator.

To recover an account whose second factor and recovery codes are lost, see [Two-factor authentication](two-factor-authentication.md#lost-device).
