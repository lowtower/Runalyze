# Update RUNALYZE

This page is about updates of version 5.0. To move from v4.3 to 5.0, follow [Upgrade from v4.3](Upgrade-from-v4.3.md).

> [!CAUTION]
> **Create a full backup before every update, and check that you can restore it.**
> Database migrations cannot be undone reliably: MariaDB does not roll back schema changes, and some migrations are irreversible. After a failed or completed migration, only the backup brings the previous state back.
>
> The backup tool inside the application only exports the data of one account and is not enough.

1. [Choose a stable release](../lamp-installation.md#choose-a-release) and read its [changelog](../../CHANGELOG.md) for required migrations and other steps.
2. Try the update on a [restored copy](Backup-and-Restore.md#restore) first if the changelog lists a migration.
3. Follow the [update instructions](../lamp-installation.md#update). They stop the background jobs, close the application during the update, create the backup, run the migrations and install the current cron file.
4. Sign in, open an activity, import a file and request an account backup under **Tools** to check the background jobs.

If a migration fails, keep `MAINTENANCE=true` and [restore the backup](Backup-and-Restore.md#restore) together with the previous revision of the code.

## Updating to the state of 2027-01-02 or later

- `Version20270102000000` empties the column `tiles` of the routes, because the tiles are smaller now. Run *Calculate missing tiles* in the database cleanup once, and after importing a backup.

## Updating to the state of 2027-01-01 or later

- `Version20270101140000` deletes the CSS styles of the dataset settings. They cannot be restored without a backup.
- `Version20270101150000` adds the table `best_effort`. Run *Calculate missing best efforts* in the database cleanup once to fill it for existing activities. Backups do not contain this table, so run it after importing a backup too.
- `Version20270101170000` empties the table `best_effort`, because the times for the critical speed are new. Run *Calculate missing best efforts* again if you already did.
- `Version20270101190000` adds the table `heart_rate_distribution` and the columns `first_threshold` and `second_threshold` of the sports. Run *Calculate missing heart rate distributions* in the database cleanup once, and after importing a backup.
- `Version20270101200000` adds the column `tiles` to the routes. Run *Calculate missing tiles* in the database cleanup once after all migrations.

## Updating to the state of 2026-12-31 or later

- Run `php bin/download-data.php places` once on LAMP. It downloads about 200,000 settlements from [GeoNames](https://www.geonames.org/) and stores them in `data/places.sqlite`. Imports use this index for the titles of activities without a title in the file. Without the index, the title is the name of the sport. The Docker setup downloads the index at startup.
- `Version20261231120000` adds the column `file_name` to the activities. Titles of existing activities do not change.
- `Version20261228160000` adds the column `season_start` to the sports. Existing sports get January, so their season is the calendar year.

## Updating to the state of 2026-12-30 or later

- Remove obsolete `NOKIA_HERE_APPID` and `NOKIA_HERE_TOKEN` overrides. Set `CARTO_API_KEY` to use the CARTO map. Saved retired map layers fall back to OpenStreetMap. See [Configuration](Configuration.md).

- Rebuild the Docker image or install Python 3.11+ for the [timezone index](../../tools/timezone/README.md). Run `php bin/download-data.php timezone` after installing dependencies on LAMP. Remove obsolete `SQLITE_MOD_SPATIALITE` overrides. The index affects future lookups only. Keep the old extension available if you need to roll back.
- FIT imports always use the Go decoder. If you previously used Perl, install Go with `sudo apt install golang-go`, rebuild the decoder during the [update](../lamp-installation.md#update) and remove `PERL_PATH` and the empty `FIT_DECODER_PATH` from `.env.local`. The default path is `/usr/local/bin/fit-decoder`.

## Updating to the state of 2026-12-28 or later

- The server now downloads elevation data from AWS and keeps it in `data/terrain-tiles`. Set `TERRAIN_TILES_DOWNLOAD=false` in `.env.local` if you do not want this. See [Configuration](Configuration.md).
- Files in `data/srtm` are no longer used. You can delete them.
- Build the program `ttbincnv` if you import `*.ttbin` files from [TomTom watches](../lamp-installation.md#tomtom-files), and remove `TTBIN_PATH` from `.env.local`. It is no longer part of the repository.
- `Version20261228230000` deletes the setting *Splits plot: use zero as axis minimum*. The laps have bars in the table instead of a chart.
- `Version20261228220000` deletes the setting *Activity view: show rows in full height*. The tables of an activity are always shown completely now.
- `Version20261228180000` deletes the setting for the background image. Save your own images from `public/assets/v2.x/img/backgrounds` if you still need them, Runalyze no longer uses this directory.
- In a development setup, rebuild the image with `docker compose build app`. Compose overrides of your own have to use `deploy/docker/` instead of `docker/`.

## Updating to the state of 2026-12-27 or later

- Go became the default FIT decoder; see the instructions for the 2026-12-30 update above.
- `Version20261227180000` converts all tables to `utf8mb4`, so that texts can contain emojis. It is irreversible.
- Reload pages that were open during the update.

## Updating to the state of 2026-12-26 or later

- Before updating, stop creating backups and posters and let the queued jobs finish. The new version cannot process them.
- Everyone has to sign in again.

## Updating to the state of 2026-12-25 or later

- Copy the header lines of `deploy/lamp/apache.conf` to your Apache configuration. The application now sends some of these headers itself.
- The nightly cron job deletes registrations that were not activated within seven days.
- Set `SYMFONY_TRUSTED_HOSTS` in `.env.local` if it is missing. The administration shows a warning without it.

## Updating to the state of 2026-12-23 or later

Queued messages are signed from this state on, and messages without a signature are rejected. Before updating, stop creating backups and posters and let the queued jobs finish. See [import and worker operations](../import-and-worker-operations.md).

## Update the database in the browser

If web updates are enabled with `UPDATE_DISABLED=no`, sign in as an administrator and open **Administration → System → Database update**. Create a backup first. Set the value back to `yes` afterwards.
