# Installation on a LAMP server

RUNALYZE runs in production on Apache, PHP-FPM and MariaDB without Docker, Redis or a permanent worker process. A cron job creates backups and posters. CI installs RUNALYZE on Ubuntu 26.04 with the files from [`deploy/lamp`](../deploy/lamp) and the steps below (`tests/shell/lamp-installation-test.sh`).

The license of the combined application is unresolved. Read [LICENSING.md](../LICENSING.md#distributing-or-hosting-the-application) before you distribute it or run it for other people.

## Choose a release

Use the exact tag or full commit ID of a stable 5.0 release on `main`. Check [the release roadmap](https://github.com/lowtower/Runalyze/issues/448) for the first release. Until it is available, keep v4.3 in production and use the [development setup](wiki/Development.md) for testing.

Replace `RELEASE_TAG_OR_COMMIT` in the commands below with the published value. Use the instructions and changelog from that revision. Run the steps in the same shell and stop if a command fails. Git calls the checkout of a specific revision a detached HEAD.

## Requirements

- PHP 8.5, preferably 8.5.14 or later, because earlier releases contain known bugs. Ubuntu 26.04 has 8.5.4 with backported security fixes. RUNALYZE runs with it, but `runalyze:install:check` shows a warning. Debian 13 has PHP 8.4. Both can get a newer version from another package source.
- MariaDB 11.8, the version in Ubuntu 26.04. CI and the development setup use it too. MySQL is untested.
- A host name with an HTTPS certificate. Browsers do not send the session cookie without HTTPS.
- Root access. The commands use `sudo` and the web server user `www-data`.

## Automated installation

Use this installer only on a fresh, dedicated Ubuntu 26.04 server (amd64). For an existing installation use [Update](#update) or [Upgrade from v4.3](wiki/Upgrade-from-v4.3.md). The [manual steps](#install) cover other layouts.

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
4. Sign in at the printed address, import an activity and check a backup under **Tools**. Make a [full backup](#back-up) before relying on the installation. Registration and email delivery are off by default. [Weather and map services](wiki/Configuration.md) are optional.

The installer stops if it finds an existing database or user named `runalyze`, local changes or Runalyze configuration files. A failure can leave installed packages, files or a partially initialized database. Keep the error message and `.env.local` private. Inspect the failed step and continue manually after correcting it. Never delete existing data or secrets to bypass a check.

## Install

1. Install the packages:

   ```sh
   sudo apt install apache2 php8.5-fpm mariadb-server composer git unzip golang-go cron \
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

3. Check out the [selected release](#choose-a-release). Stop unless Git reports the selected revision. Only `data` and `var` belong to the web server:

   ```sh
   release='RELEASE_TAG_OR_COMMIT'
   sudo git clone --branch main --no-checkout https://github.com/lowtower/Runalyze.git /var/www/runalyze
   cd /var/www/runalyze
   sudo git merge-base --is-ancestor "$release" origin/main &&
       sudo git switch --detach "$release" &&
       sudo git log -1 --oneline
   sudo mkdir -p data/{backup-tool/{backup,import},cache,import,poster,sessions,views} \
       var/{cache,email,log,poster,queue,sessions,tmp}
   sudo chown -R www-data:www-data data var
   ```

4. Create the configuration, fill in the empty values and replace `runalyze.example.org` with your host name, also in `SYMFONY_TRUSTED_HOSTS`. `.env` lists all other settings, such as keys for weather and map services:

   ```sh
   sudo install -m 640 -g www-data .env.dist .env.local
   sudoedit .env.local
   ```

5. Install the PHP libraries and build the program that reads FIT files:

   ```sh
   sudo composer install --no-dev --no-scripts --optimize-autoloader
   sudo env GOBIN=/usr/local/bin CGO_ENABLED=0 go install -C tools/fit-decoder -trimpath .
   ```

   `FIT_DECODER_PATH` in `.env.local` changes the path. If it is empty, RUNALYZE reads FIT files with the older Perl script, which needs the package `perl` but not Go.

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
sudo /opt/venv/bin/pip install --no-deps -r deploy/docker/python/poster.lock vendor/runalyze/gpxtrackposter/.
```

`PYTHON3_PATH` and `RSVG_PATH` in `.env.local` change the paths.

## TomTom files

The import of `*.ttbin` files from TomTom watches needs the program `ttbincnv`:

```sh
sudo apt install gcc libc6-dev libcurl4-openssl-dev libprotobuf-c-dev libusb-1.0-0-dev
sudo tools/ttbincnv/build.sh /usr/local/bin/ttbincnv
```

`TTBIN_PATH` in `.env.local` changes the path. Build the program again after an upgrade of the operating system, or when `tools/ttbincnv/build.sh` has changed. Other files can be imported without it.

## Background jobs

The first cron job handles the `backup` and `poster` queues every minute. Check them with:

```sh
sudo -u www-data php bin/console messenger:stats
sudo -u www-data php bin/console messenger:failed:show
```

Administrators can also retry or remove failed jobs under *Administration > System > Failed background jobs*.

The same *System* page shows pending database migrations and directories that the web server cannot write to. It can also send a test mail to the administrator.

The second cron job runs every night. It deletes user backups and posters after five days, and uploads that were not imported and registrations that were not activated after seven days. `BACKUP_STORAGE_PERIOD` and `POSTER_STORAGE_PERIOD` in `.env.local` change the first two periods.

Always run the console as `www-data`. Files that belong to another user in `var` can stop the application.

The limits for registrations, password recovery, backups and posters are stored in `var`. They and the sessions in `data/sessions` are local files, so an installation cannot be spread over several web servers.

## Logs

For checks by symptom, see [Troubleshooting](wiki/Troubleshooting.md).

RUNALYZE writes its errors to `var/log/symfony-<date>.log` and to the system log. The other files in `var/log` cover the job queues, console commands, weather and map services, and activity uploads. Each rotating file handler keeps up to seven log files. Apache writes to `/var/log/apache2/runalyze_error.log`.

## Back up

This command saves the database, the directory `data`, the file `.env.local` and the revision of the code in a new directory below `/var/backups/runalyze`, and prints its name:

```sh
sudo /var/www/runalyze/deploy/lamp/backup.sh /var/backups/runalyze
```

Only root can read the backups, because they contain secrets and health data. Keep an encrypted copy on another machine. The command above keeps every backup.

`APP_SECRET` in `.env.local` encrypts the secrets of [two-factor authentication](two-factor-authentication.md#storage-and-app_secret) and signs queued messages. Keep it when you restore or move an installation.

The backups that users create under **Tools** only contain their own account and do not replace this one.

### Schedule backups and limit retention

To keep the latest 14 scheduled backups, add this line to the root crontab (`sudo crontab -e`). Replace any existing daily `backup.sh` entry. Choose a positive number of backups to keep, including the new one.

```crontab
45 2 * * * /var/www/runalyze/deploy/lamp/maintenance.sh backup --keep 14 > /dev/null
```

Preview the next run before lowering the count. This command lists the directories that would be removed without creating or deleting backups.

```sh
sudo /var/www/runalyze/deploy/lamp/maintenance.sh backup --keep 14 --dry-run
```

The job creates a backup in `/var/backups/runalyze`, [checks it](#check-a-backup) and marks it with `.scheduled`. Only then does it remove the oldest marked backups by timestamp. Allow space for one more backup and its temporary extraction. A failed backup or check leaves the previous backups in place.

Manual backups, backups from earlier cron entries, safety backups from updates and restores, and incomplete directories stay outside this limit. To keep a scheduled backup indefinitely, remove its `.scheduled` file before the next run. Monitor free space and review unmarked backups separately. `BACKUP_STORAGE_PERIOD` only affects account exports.

### Check a backup

Check a trusted backup on the same server while the site and scheduled jobs keep running. Use the directory printed by `backup.sh`.

```sh
sudo /var/www/runalyze/deploy/lamp/maintenance.sh verify /var/backups/runalyze/2026-12-25-024500
```

The check reads the entire database dump and looks for table definitions. It verifies the checksums and Git revision, extracts the files into a temporary directory and checks the saved configuration. Allow space for the extracted files. The check runs no SQL. To test the import itself, [restore the backup on a separate server](#manual-restore).

## Automated maintenance

Use `deploy/lamp/maintenance.sh` for updates within 5.0 and for recovery on the **same dedicated server**. Both commands stop Apache and PHP-FPM for every site. On shared servers, arrange a maintenance window for all affected sites. Use the manual steps below for custom setups or when the installed release lacks the script.

The script expects the checkout in `/var/www/runalyze`, the local database and user `runalyze`, the settings from step 4 in `.env.local` and the matching cron file from step 7. Allow space for a safety backup and its temporary extraction. Recovery also needs space for the extracted backup you selected. Pause any additional writers. The script waits up to two minutes for the scheduled jobs and other backups to finish.

### Preview an update

Read the [update notes](wiki/Updating.md) and [choose a stable release](#choose-a-release). Use an exact tag or a full commit ID on `origin/main` that includes your current revision.

```sh
cd /var/www/runalyze
sudo deploy/lamp/maintenance.sh update RELEASE_TAG_OR_COMMIT --dry-run
```

The preview fetches Git tags and updates `origin/main`. It checks the release history, required files and commands, local configuration, cron file, backup path and root access to the database. It prints both revisions and lists changes to deployment files, configuration, dependencies and migrations. Apache, PHP-FPM and cron keep running. The preview creates no backup and leaves the checkout and database unchanged.

The preview does not build the release or run migrations. Test the update on a restored copy before changing production.

### Install a release

Apply any required changes to your server configuration. The update repeats the [preview checks](#preview-an-update) before taking the site offline.

```sh
cd /var/www/runalyze
sudo deploy/lamp/maintenance.sh update RELEASE_TAG_OR_COMMIT
```

Keep the path printed after `Safety backup`. The script saves the current installation and [checks the safety backup](#check-a-backup) before switching revisions. It installs dependencies, builds the FIT decoder, runs migrations and sets up the queues. It checks the migration status before starting the services and installing the new cron file.

If a migration fails, Apache and PHP-FPM stay stopped and the schedule stays in `/etc/cron.d/runalyze.disabled`. Do not reboot or restart services. MariaDB may already have committed changes. The script never rolls back automatically.

### Find the pre-update backup

If you lost the terminal output, run the following command on the server. It reads the current Git revision and the state of the cron file without starting services or accessing the database.

```sh
cd /var/www/runalyze
sudo deploy/lamp/maintenance.sh status
```

If `status` reports `Resume available`, follow [Resume after an interrupted safety backup](#resume-after-an-interrupted-safety-backup). Otherwise, with `Schedule: paused`, look for `Pre-update backup`. The update records this path in the disabled cron file after checking the backup and before switching revisions. It survives failed restore attempts. A newer backup can contain the partially migrated database.

[Verify the recorded backup](#check-a-backup) before using it for [recovery](#recover-from-a-backup). If the path is missing or unavailable, stop and identify a known good backup from before the update. A successful update or restore removes the record and keeps the backup.

### Resume after an interrupted safety backup

If the safety backup fails before the update or restore changes the installation, the services can stay stopped. Check the original error and fix the cause, such as a full backup disk. To bring the previous installation back online, run the second command only if the first reports `Safety backup interrupted. Resume available.`

```sh
sudo /var/www/runalyze/deploy/lamp/maintenance.sh status
```

```sh
sudo /var/www/runalyze/deploy/lamp/maintenance.sh resume
```

The command checks the original Git revision, the paused schedule and the migration status before starting PHP-FPM, Apache and the scheduled jobs. It leaves the database and application files in place. Check that you can sign in. Retry the update or restore separately when ready.

Once the script starts switching revisions, `resume` is disabled, even for a restore of the same revision. After a failed migration, keep the site offline and [recover from the pre-update backup](#recover-from-a-backup).

### Preview a restore

Use only a trusted backup created by this installation. Checksums detect damaged files but cannot prove who created them. Replace the example path with the exact directory printed by the backup command, without a trailing slash.

```sh
cd /var/www/runalyze
sudo deploy/lamp/maintenance.sh restore /var/backups/runalyze/2026-12-25-024500 --dry-run
```

The preview [checks the backup](#check-a-backup) and the requirements for restoring it on this server, including root access to the current database. It also checks that the application user `runalyze` can open the local database with the password in the saved `.env.local`. It shows the current and saved revisions and reports whether `.env.local` differs without printing credentials. It warns if the backup contains the manual update setting `MAINTENANCE=true`.

The preview extracts the files temporarily. It leaves the site and scheduled jobs in their current state, even after an interrupted update. It does not import the dump. Practice a full restore on a separate server.

If the saved login fails, the preview and the confirmed restore both stop before taking the site offline. Restoring the database does not reset the MariaDB user's password. Check whether it changed after the backup. Keep the original backup intact. If you need to use a different password, follow the [manual restore](#manual-restore) and set the current `DATABASE_PASSWORD` in the restored `.env.local` before clearing the cache.

Use one literal `DATABASE_PASSWORD` assignment on a single line. The installer generates a password that the check can read even if Composer failed. Quoted values require the installed Symfony Dotenv component. The check rejects command substitutions.

### Recover from a backup

**This replaces the database, `data` and `.env.local`.** Use the same backup directory you checked in the [restore preview](#preview-a-restore). Replace `--dry-run` with `--confirm-restore`.

```sh
cd /var/www/runalyze
sudo deploy/lamp/maintenance.sh restore /var/backups/runalyze/2026-12-25-024500 --confirm-restore
```

The script verifies the checksums, the revision and the archived files before taking the site offline. It saves the current state separately and checks that safety backup before replacing anything. If this check fails, the site stays offline. Check whether [resuming the original installation](#resume-after-an-interrupted-safety-backup) is available. Keep the original backup if recovery fails. Check the error before restarting services. If the preview warned about `MAINTENANCE=true`, remove that line from the restored `.env.local` with `sudoedit .env.local` when you are ready to reopen the site. After recovery, sign in again, open an activity and test a FIT import.

Use the [manual restore](#manual-restore) for a new server, for backups without `SHA256SUMS`, or if the current database cannot be backed up.

## Restore

For the standard installation, [preview the restore](#preview-a-restore) before [automated recovery](#recover-from-a-backup).

### Manual restore

These steps replace the database and all files in `data` with the backup. On a new server, first follow steps 1 to 5, 7 and 8 of the installation, and give the database user the password from the saved `.env.local`.

1. Stop the web server and pause the cron jobs. If automated maintenance already paused the schedule, keep the disabled file until recovery succeeds. If both cron files exist, stop and resolve the conflict first.

   ```sh
   cd /var/www/runalyze
   sudo systemctl stop apache2
   if [ ! -f /etc/cron.d/runalyze.disabled ]; then
       sudo mv /etc/cron.d/runalyze /root/runalyze.cron
   fi
   sudo -u www-data flock var/worker.lock true
   ```

2. Restore the code, the database and the files. Replace the directory name with that of your backup. If Git cannot check out the saved revision, stop before dropping the database.

   ```sh
   backup=/var/backups/runalyze/2026-12-25-024500
   sudo git switch --detach "$(sudo cat "$backup/revision")"
   sudo mariadb --execute='DROP DATABASE runalyze; CREATE DATABASE runalyze CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
   sudo zcat $backup/database.sql.gz | sudo mariadb runalyze
   sudo rm -r data
   sudo tar --extract --gzip --preserve-permissions --file=$backup/files.tar.gz
   sudo composer install --no-dev --no-scripts --optimize-autoloader
   ```

3. Rebuild the FIT decoder from the restored revision. The backup does not include the executable in `/usr/local/bin`. Skip this command if the restored revision has no `tools/fit-decoder` directory or if you use the Perl reader (`FIT_DECODER_PATH=` in `.env.local`).

   ```sh
   sudo env GOBIN=/usr/local/bin CGO_ENABLED=0 go install -C tools/fit-decoder -trimpath .
   ```

   If you use a custom `FIT_DECODER_PATH`, install the rebuilt executable at that path.

4. If the backup was created during an update, remove `MAINTENANCE=true` from `.env.local`. Clear the cache and check the migration status. Stop if the check fails. Start PHP-FPM and Apache and restore the schedule.

   ```sh
   sudo -u www-data php bin/console cache:clear &&
   sudo -u www-data php bin/console --no-interaction doctrine:migrations:up-to-date &&
   sudo systemctl start php8.5-fpm apache2 &&
   if [ -f /etc/cron.d/runalyze.disabled ]; then
       sudo install -m 644 deploy/lamp/crontab /etc/cron.d/runalyze &&
           sudo rm /etc/cron.d/runalyze.disabled
   else
       sudo mv /root/runalyze.cron /etc/cron.d/runalyze
   fi
   ```

All users have to sign in again. When testing a restore on a separate server, import a sample FIT file to check the decoder. Keep the saved revision checked out until the [next update](#update).

## Update

For the standard installation, use [the update command](#install-a-release).

### Manual update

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

If the installation predates 2026-12-25 and lacks `deploy/lamp/backup.sh`, get the script from the selected release before step 1.

```sh
sudo git checkout "$release" -- deploy/lamp/backup.sh
```

1. Set `MAINTENANCE=true` in `.env.local`. Stop the cron jobs, wait for a running job and create a backup:

   ```sh
   cd /var/www/runalyze
   sudo mv /etc/cron.d/runalyze /root/runalyze.cron
   sudo -u www-data flock var/worker.lock true
   sudo deploy/lamp/backup.sh /var/backups/runalyze
   ```

2. Update the code and the database:

   ```sh
   sudo git switch --detach "$release"
   sudo composer install --no-dev --no-scripts --optimize-autoloader
   sudo env GOBIN=/usr/local/bin CGO_ENABLED=0 go install -C tools/fit-decoder -trimpath .
   sudo -u www-data php bin/console cache:clear
   sudo -u www-data php bin/console doctrine:migrations:migrate
   sudo -u www-data php bin/console messenger:setup-transports
   ```

3. Look for changes that belong into your own configuration, such as new settings or headers:

   ```sh
   sudo git diff "$previous" HEAD -- deploy/lamp .env .env.dist
   ```

4. Remove `MAINTENANCE=true` and start the cron jobs with the current version of the file:

   ```sh
   sudo cp deploy/lamp/crontab /etc/cron.d/runalyze
   sudo rm /root/runalyze.cron
   ```

The first update to a version with `tools/fit-decoder` also needs `sudo apt install golang-go` before step 2.

`ttbincnv` is no longer part of the repository. To keep importing `*.ttbin` files, build it as described under [TomTom files](#tomtom-files) and remove an old `TTBIN_PATH` from `.env.local`.

MariaDB cannot roll back schema changes, and some migrations are irreversible. If one fails, [restore](#restore) the backup from step 1. Do not run `doctrine:migrations:migrate --dry-run` on production. The data migrations of 2016 and 2017 write to the database even then. The [update preview](#preview-an-update) never invokes Doctrine.

## Administrators

Give an existing, activated account administrator rights with:

```sh
sudo -u www-data php bin/console runalyze:admin:promote username
```
