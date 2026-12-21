# Install RUNALYZE with Docker Compose

**The single-file installer is planned, but no verified download is available yet.** Track [release availability](https://github.com/lowtower/Runalyze/issues/448) and the [clean installation test](https://github.com/lowtower/Runalyze/issues/716). To try the app today, use the [local development setup](Development.md).

## Planned quick start

1. Save the release's `docker-compose.yaml` in an empty directory.
2. Optionally add [weather and map keys](Configuration.md) at the top of the file. Leave them empty for local activity imports. Keep the file private.
3. In that directory, run `docker compose up -d`.

The first start should prepare storage and the database automatically. You should only need to create your first account in the browser.

## Other installation options

- [Signed release bundle](Release-Bundle.md) for operators managing the database, workers, proxy and release verification.
- [Update an existing bundle](Updating.md) or [restore a backup](Backup-and-Restore.md).
