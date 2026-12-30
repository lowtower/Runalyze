# Back up and restore RUNALYZE

> [!IMPORTANT]
> **A backup is mandatory before every update**, not optional. The backup also contains the revision of the code, because an older revision may not work with a database that has already been migrated.

A full backup consists of the database, the directory `data`, the file `.env.local` and the revision of the code. It contains passwords and health data. Keep an encrypted copy on another machine.

The backups that users create under **Tools** only contain their own account and do not replace a full backup.

## Back up

Run this command as root. It prints the name of the new directory:

```sh
sudo /var/www/runalyze/deploy/lamp/backup.sh /var/backups/runalyze
```

The name of an unfinished backup ends with `.incomplete`. Manual backups and safety backups stay in place until you remove them. For daily backups, [set a retention count in the root crontab](../lamp-installation.md#schedule-backups-and-limit-retention). Only scheduled backups created with `--keep` count towards the limit.

[Check the backup](../lamp-installation.md#check-a-backup) with `maintenance.sh verify` while the site is online. This checks the files without importing the database. Keep testing a full restore on a separate server.

## Restore

On the original server, [preview the restore](../lamp-installation.md#preview-a-restore) with `maintenance.sh restore BACKUP --dry-run`. This checks the server, compares revisions and tests the saved application password against the local database. A full backup does not reset the MariaDB account password. Follow the [recovery steps](../lamp-installation.md#recover-from-a-backup) to replace the database, `data` and `.env.local`.

On a new server, follow the [manual restore steps](../lamp-installation.md#manual-restore).

When testing on a separate server, set `MAILER_DSN=null://null` in `.env.local` there before you start the cron jobs, so that the copy sends no mail.

Afterwards, check signing in, the activity history and stored files. All users have to sign in again.

Queued jobs and saved authenticator apps depend on `APP_SECRET`, so always restore the matching `.env.local`.
