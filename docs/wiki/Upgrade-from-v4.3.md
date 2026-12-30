# Upgrade from v4.3

These steps move an installation of v4.3 to version 5.0. The database is migrated, so activities, accounts and settings are kept.

The steps were tested with generated data for two versions: the original [v4.3.0](https://github.com/Runalyze/Runalyze/releases/tag/v4.3.0) and the tag `v4.3.0_modernised` of this fork. Both databases ran on MariaDB 11.8. All steps were carried out on a new server with Ubuntu 26.04. Dumps from MySQL were not tested.

> [!CAUTION]
> [Choose a stable 5.0 release](../lamp-installation.md#choose-a-release) before stopping v4.3. If no release is available, leave v4.3 running.
>
> **Keep the old installation and a full backup until you have checked the new one.** The migrations cannot be undone. Version 4.3 does not work with a migrated database.

Install version 5.0 in a new directory or on a new server. It needs other versions of PHP and MariaDB than v4.3, see the [requirements](../lamp-installation.md#requirements).

## 1. Finish and back up the old installation

1. Let the queued backups and posters finish, because version 5.0 does not take over the old queue. In the directory of the old installation, run this command as the user that runs its cron jobs:

   ```sh
   php bin/console --env=prod runalyze:queue:consume --stop-when-empty
   ```

2. Stop the old web server and the old cron jobs, so that no data changes any more.
3. Save the database and the directory of the old installation. Replace the names with those from `data/config.yml`:

   ```sh
   umask 077
   mariadb-dump --single-transaction runalyze_old | gzip > runalyze-v4.3.sql.gz
   tar --create --gzip --file=runalyze-v4.3-files.tar.gz /path/to/old/runalyze
   ```

Do not use the JSON backups from **Tools** for the upgrade. Version 5.0 only imports backups of the same version.

## 2. Install version 5.0

Follow steps 1 to 5 of the [installation guide](../lamp-installation.md#install). **Skip step 6**, because it creates an empty database and a new administrator.

The settings from `data/config.yml` now belong in `.env.local`. Most names are the same in capital letters. These are different:

| v4.3 (`data/config.yml`) | 5.0 (`.env.local`) |
| --- | --- |
| `secret` | `APP_SECRET`, generate a new value |
| `smtp_host`, `smtp_port`, `smtp_security`, `smtp_username`, `smtp_password` | `MAILER_DSN`, for example `smtp://user:password@mail.example.org:587` |
| `meteostatnet_api_key` | `METEOSTAT_API_KEY` |
| `router.request_context.*` | `MAIL_LOCALDOMAIN`, the address of the installation, for example `https://runalyze.example.org` |
| `perl_path`, `python3_path`, `ttbin_path` | leave them out, because the installation guide installs other programs |
| `garmin_api_key`, `darksky_api_key`, `inkscape_path` | no longer used |

Set `DATABASE_PREFIX` if the old installation did not use `runalyze_`. See [Configuration](Configuration.md) for the other settings.

## 3. Copy your own files

Copy your own notification templates from `data/views/notifications` to the same directory of the new installation. The notification page fails if a template is missing.

Files in `data/srtm` are no longer used. The server downloads elevation data itself, see [Configuration](Configuration.md).

Then give the files to the web server:

```sh
sudo chown -R www-data:www-data data
```

Do not copy `data/cache` and `data/sessions`.

## 4. Import and migrate the database

Import the backup into the empty database from step 2 of the installation guide, then migrate it:

```sh
cd /var/www/runalyze
zcat /path/to/runalyze-v4.3.sql.gz | sudo mariadb runalyze
sudo -u www-data php bin/console cache:clear
sudo -u www-data php bin/console runalyze:update
```

- If you run the optional `runalyze:update --dry-run` before the first migration, it may report that the metadata storage is not up to date. The update runs Doctrine Migrations, which corrects this, then sets up Messenger transports. Do not continue if the update fails.
- Do not run `runalyze:install` or `runalyze:install:check` on an imported database. They are for fresh setup. After the migrations and Messenger setup, run `sudo -u www-data php bin/console runalyze:system:status` to check the existing installation.
- If a migration fails, create the database again and import the backup again before the next attempt.

Version 5.0 has an administration area. Give your account access to it:

```sh
sudo -u www-data php bin/console runalyze:admin:promote username
```

Then continue with steps 7 and 8 of the [installation guide](../lamp-installation.md#install).

## 5. Check the result

1. Sign in with your old password. Everyone has to sign in again.
2. Compare the number of activities and the values of some activities with the old installation.
3. Request a backup under **Tools** to check the background jobs.
4. Open **Tools → Database cleanup**, choose **Loop through activities** and select **Recalculate elevation**.

Version 4.3 counted gaps in the elevation data as 0 m, so some activities show far too much elevation, up to 65535 m. The recalculation corrects the route. To correct the activity too, also select **Overwrite manual values**.

> [!WARNING]
> **Overwrite manual values** replaces the elevation of all activities, including the values that you entered yourself. To keep them, correct single activities instead: open **More about elevation** in the activity and choose **apply data**.

## What changes

- The original v4.3.0 stored the perceived exertion (RPE) on the Borg scale from 6 to 20. The migration converts it to the scale from 1 to 10.
- Texts can contain emojis. The migration converts all tables to `utf8mb4`.
- Existing links to shared activities still work.
- VO2max and TRIMP are calculated as before. A recalculation in both versions gave the same results, apart from rounding.

The [changelog](../../CHANGELOG.md) lists all other changes.
