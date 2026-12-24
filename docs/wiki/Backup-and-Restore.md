# Back up and restore RUNALYZE

> [!IMPORTANT]
> **A backup is mandatory before every update**, not optional. Note the revision of the code as well: an older revision may not work with a database that has already been migrated.

A full backup consists of the database, the directory `data` and the file `.env.local`. It contains passwords and personal data. Keep an encrypted copy on another machine.

The commands use the paths of the [installation guide](../lamp-installation.md).

## Back up

1. Move `/etc/cron.d/runalyze` to `/root/runalyze.cron` and set `MAINTENANCE=true` in `/var/www/runalyze/.env.local`. This keeps the database and the files consistent.
2. Save the three parts and the revision:

   ```sh
   sudo mkdir -p -m 700 /var/backups/runalyze
   sudo mariadb-dump --single-transaction --result-file=/var/backups/runalyze/database.sql runalyze
   sudo tar -C /var/www/runalyze -czf /var/backups/runalyze/files.tar.gz data .env.local
   sudo git -C /var/www/runalyze rev-parse HEAD
   sudo tail -n 1 /var/backups/runalyze/database.sql
   ```

   The last line of a complete dump starts with `-- Dump completed`. The commands overwrite an earlier backup, so move it away first.
3. Remove `MAINTENANCE=true` and move the cron file back.

## Restore

Practice this on a separate server before you need it. Set `MAILER_DSN=null://null` there, so that it sends no mail.

1. On a new server, follow steps 1 to 3 and step 5 of the [installation guide](../lamp-installation.md#install). Check out the noted revision before step 5, and use the database password from the saved `.env.local`. On the existing server, stop the cron job as above, set `MAINTENANCE=true`, move `data` away, and drop and create the database `runalyze` again.
2. Restore the database and the files:

   ```sh
   sudo sh -c 'mariadb runalyze < /var/backups/runalyze/database.sql'
   sudo tar -C /var/www/runalyze -xzpf /var/backups/runalyze/files.tar.gz
   cd /var/www/runalyze
   sudo -u www-data php bin/console cache:clear
   sudo -u www-data php bin/console doctrine:migrations:up-to-date
   ```

3. On a new server, continue with steps 7 and 8 of the installation guide. On the existing server, move the cron file back.
4. Remove `MAINTENANCE=true` from `.env.local`. Check signing in, the activity history and stored files.

Queued jobs and saved authenticator apps depend on `APP_SECRET`, so always restore the matching `.env.local`.
