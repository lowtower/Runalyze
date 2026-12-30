# Back up and restore RUNALYZE

> [!IMPORTANT]
> **A backup is mandatory before every update**, not optional. The backup also contains the revision of the code, because an older revision may not work with a database that has already been migrated.

Every server backup includes the database, the directory `data`, the file `.env.local` and the Git revision. By default, you need Git to recover the code at that revision. Backups contain passwords and health data. Keep an encrypted copy on another machine.

The backups that users create under **Tools** only contain their own account and do not replace a full backup.

## Back up

Run this command as root. It prints the name of the new directory:

```sh
sudo /var/www/runalyze/deploy/lamp/backup.sh /var/backups/runalyze
```

Before an update, we recommend adding `--include-source` to save the committed code as `source.tar.gz`. The archive excludes Git history, local changes and installed dependencies.

```sh
sudo /var/www/runalyze/deploy/lamp/backup.sh --include-source /var/backups/runalyze
```

[Check the backup](../lamp-installation.md#check-a-backup) before continuing. The name of an unfinished backup ends with `.incomplete`. The script does not delete old backups. The [installation guide](../lamp-installation.md#back-up) shows how to create a backup every day.

## Restore

Follow the [steps in the installation guide](../lamp-installation.md#restore). They describe the same server and a new one, and they replace the current database and all files in `data`.

Practice this on a separate server before you need it. Set `MAILER_DSN=null://null` in `.env.local` there before you start the cron jobs, so that the copy sends no mail.

Afterwards, run the [installation status check](../lamp-installation.md#check-the-installation) and check signing in, the activity history and stored files. Do not run the fresh installation command against a restored database. All users have to sign in again.

Queued jobs and saved authenticator apps depend on `APP_SECRET`, so always restore the matching `.env.local`.
