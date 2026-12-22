# Back up and restore RUNALYZE

> [!IMPORTANT]
> **A backup is mandatory before every update**, not optional. Keep the matching release with it: an older release may not work with a database that has already been migrated.

A full system backup includes all seven persistent volumes. Store the matching release and private environment file separately. Protect backups as sensitive data and keep an encrypted copy off the host.

## Cold backup

Use the installed bundle, Bash, GNU coreutils, GNU tar and util-linux flock. Schedule downtime, prevent automated restarts and stop external writers. Use the actual project name and a persistent operator-owned directory outside the release. Create the directory only once. Stop on any error.

```bash
project=runalyze-prod
mkdir -m 700 /srv/runalyze/backups
./compose.sh ../runalyze-prod.env --project-name "$project" --profile garmin stop -t 120 app worker-backup worker-poster worker-garmin
./compose.sh ../runalyze-prod.env --project-name "$project" stop -t 120 db redis
./backup.sh ../runalyze-prod.env "$project" /srv/runalyze/backups
```

Omit `worker-garmin` if absent. Keep containers and volumes in place. Check for seven archives, checksums and release metadata. After a successful routine backup, restart with the original project and profiles, check health and restore traffic. See [cold backup details](../../docker/release/README.md#cold-system-backup).

## Test recovery

1. Use the matching verified release on an isolated host with Python 3, matching storage and UID/GID mappings, and the original images available locally. Prepare a private recovery configuration with the original database credentials and app secret, a different port and a fresh project name ending in `-recovery`. Prevent outbound messages and public traffic.
2. Follow [non-destructive recovery](../../docker/release/README.md#non-destructive-recovery) with the completed backup directory and `restore.sh`. Confirm that all target volumes are new before passing `--confirm-new-volumes`.
3. Start the recovered database and Redis first. Run the documented checks before starting the recovered application. Verify login, activity history and stored files. Keep the original volumes until recovery is proven.
