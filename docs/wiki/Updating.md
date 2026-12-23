# Update an existing release

> [!CAUTION]
> **Create a full backup before every update, and check that you can restore it.**
> Database migrations cannot be undone reliably: MariaDB does not roll back schema changes, and some migrations are irreversible. After a failed or completed migration, only the backup brings the previous state back.
>
> The helper below creates a cold backup before it migrates. If you migrate by hand, follow [Back up and restore](Backup-and-Restore.md) first. The backup tool inside the application only exports the data of one account and is not enough.

Use this procedure for a bundle installation with unchanged service layout, database and Redis images, and private settings. For infrastructure changes, plan a separate migration. Never run the fresh installer against existing data.

1. Keep the current bundle and private configuration. [Verify the candidate](Release-Bundle.md) in a separate directory and review the [changelog](../../CHANGELOG.md).
2. Rehearse the upgrade and [recovery](Backup-and-Restore.md) on an isolated copy. Schedule downtime, stop external writers and automated restarts, and block traffic.
3. Read the [controlled upgrade instructions](../../docker/release/README.md#controlled-application-upgrade) for your version. From the **candidate** directory, substitute the actual current directory, private file, existing project name and backup directory.

```sh
./deploy.sh /srv/runalyze/releases/current-release /srv/runalyze/runalyze-prod.env runalyze-prod /srv/runalyze/backups --confirm-upgrade
```

The helper performs a cold backup and migration. On failure keep traffic blocked and preserve the logs and volumes. A database change may require restoring the matching backup with its original release. Switching images alone can leave an incompatible schema.

After success check the app and worker health, HTTPS login and a saved activity before reopening access. Record which release is now active.

## Updating to the state of 2026-12-23 or later

Queued messages are signed from this state on, and messages without a signature are rejected. Before updating, stop creating backups and posters and let the workers finish. See [import and worker operations](../import-and-worker-operations.md).

## Update the database in the browser

If web updates are enabled with `UPDATE_DISABLED=no`, sign in as an administrator and open **Administration → System → Database update**. Create a backup first. Production Compose deployments use the documented database maintenance command instead.
