# Update RUNALYZE

> [!CAUTION]
> **Create a full backup before every update, and check that you can restore it.**
> Database migrations cannot be undone reliably: MariaDB does not roll back schema changes, and some migrations are irreversible. After a failed or completed migration, only the backup brings the previous state back.
>
> The backup tool inside the application only exports the data of one account and is not enough.

1. Read the [changelog](../../CHANGELOG.md) for required migrations and other steps.
2. Try the update on a [restored copy](Backup-and-Restore.md#restore) first if the changelog lists a migration.
3. Follow the [update instructions](../lamp-installation.md#update). They stop the background jobs, close the application during the update and run the migrations.
4. Sign in, open an activity and request an account backup under **Tools** to check the background jobs.

If a migration fails, keep `MAINTENANCE=true` and [restore the backup](Backup-and-Restore.md#restore) together with the previous revision of the code.

## Updating to the state of 2026-12-23 or later

Queued messages are signed from this state on, and messages without a signature are rejected. Before updating, stop creating backups and posters and let the queued jobs finish. See [import and worker operations](../import-and-worker-operations.md).

## Update the database in the browser

If web updates are enabled with `UPDATE_DISABLED=no`, sign in as an administrator and open **Administration → System → Database update**. Create a backup first. Set the value back to `yes` afterwards.
