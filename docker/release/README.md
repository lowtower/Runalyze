# RUNALYZE standalone release

This bundle contains the exact four application image digest references verified by the publishing workflow. It requires Docker Engine with Docker Compose v2, Bash, GNU coreutils, persistent container storage and access to GHCR. No source checkout, Composer, PHP or local application build is required. The initial release platform is linux/amd64. MariaDB and Redis use upstream tag-plus-digest references pinned in the checksummed Compose file. The tag is descriptive; the digest selects the image. The four application references remain in images.json and release.env.

## Verify and configure

Obtain the release artifact (archive, adjacent .sha256 file and attestation.jsonl) from a successful authorized publishing workflow run. Use a current GitHub CLI to verify the signed provenance **before extracting or executing anything**. Obtain the expected full source commit independently from the approved release revision, not from the unverified archive.

```bash
export GH_REPO=lowtower/Runalyze
archive='runalyze-release-REPLACE-WITH-ACTUAL-FILENAME.tar.gz'
# Set archive to the actual filename and EXPECTED_COMMIT to the approved full SHA.
for file in "$archive" "$archive.sha256"; do
    gh attestation verify "$file" --bundle attestation.jsonl --repo "$GH_REPO" \
      --signer-workflow "$GH_REPO/.github/workflows/ci.yml" \
      --source-ref refs/heads/main --source-digest "$EXPECTED_COMMIT" \
      --deny-self-hosted-runners || exit 1
done
sha256sum --strict --check "$archive.sha256" || exit 1
```

After extracting the verified archive, run `sha256sum --strict --check SHA256SUMS` inside the extracted directory before executing its scripts. Verify the four OCI references independently (jq and read-only registry authentication may be required):

```bash
references="$(jq -er '.images[].reference' images.json)" || exit 1
while IFS= read -r reference; do
    gh attestation verify "oci://$reference" --repo "$GH_REPO" \
      --signer-workflow "$GH_REPO/.github/workflows/ci.yml" \
      --source-ref refs/heads/main --source-digest "$EXPECTED_COMMIT" \
      --deny-self-hosted-runners || exit 1
done <<< "$references"
```

Stop on any verification failure. These manual verification steps are prerequisites to deployment; the Compose and maintenance wrappers still check local integrity, not signatures. Signatures establish provenance, not vulnerability absence. A failed publishing run can leave images or attestations in GHCR; their presence alone is not authorization to deploy.

Create a private configuration outside the extracted release directory:

```sh
umask 077
cp -n .env.compose.prod.example ../runalyze-prod.env
chmod 600 ../runalyze-prod.env
```

Set independent random values for the application secret, database password and database root password, and set the external HTTPS origin. Configure the exact trusted reverse proxy addresses, mail settings and registration policy as appropriate. Do not put image references in this private file. The immutable release references come from release.env. Keep the private file and backups across releases; never commit them or include them in a release artifact.

Authenticate to GHCR using read-only package access if required. The wrapper uses explicit Compose and environment files and checks bundle integrity on every invocation. Use the same Compose project name across updates. Avoid inherited PROD_* or COMPOSE_* variables; host environment values take precedence over interpolation files. The wrapper rejects inherited application image references. Do not bypass these safeguards or manually modify bundle files.

## Fresh installation only

The following commands are for a new empty database, not an upgrade. Ensure the project and volumes are new and the app and all workers are stopped. Use the optional Garmin profile only when needed. Choose the administrator username and email, and put the password in a private file readable by the one-shot container as `www-data`. The administrator can then sign in through the normal login.

```sh
./compose.sh ../runalyze-prod.env config --quiet
./compose.sh ../runalyze-prod.env --profile garmin pull
./compose.sh ../runalyze-prod.env up -d --wait --wait-timeout 180 db redis
./compose.sh ../runalyze-prod.env run --rm --no-deps --pull never volume-init
./compose.sh ../runalyze-prod.env run --rm --no-deps --pull never \
  -e RUNALYZE_ADMIN_USERNAME=operator -e RUNALYZE_ADMIN_EMAIL=operator@example.org \
  -v /absolute/path/to/admin-password:/run/secrets/runalyze_admin_password:ro \
  database-check bash docker/prepare-production-database.sh install
./compose.sh ../runalyze-prod.env up -d --no-build --pull never
./compose.sh ../runalyze-prod.env ps -a
```

Stop if any command fails. Verify volume-init and database-check exited successfully, app health and worker startup, HTTPS proxy configuration and representative application functions before exposing the service.

## Existing installations

> [!CAUTION]
> **Never upgrade without a complete backup that you have restored successfully at least once.** MariaDB cannot roll back schema changes, and some migrations are irreversible, including `Version20261222120000`. Switching back to the previous images is not enough after that; you need the matching backup.
>
> `deploy.sh` creates a cold backup before it migrates. If you run the `migrate` action yourself, create the [cold system backup](#cold-system-backup) first.

Do not use the empty-database installer on an existing database. Retain the previous bundle and private configuration, stop all app and worker containers including Garmin, take consistent database and persistent-volume backups, and validate restore and migration on a disposable copy first. The database maintenance command supports an explicit migrate action, not an automatic migration at application startup. Never delete persistent volumes automatically. A schema-changing upgrade may require restoration of the matching backup rather than merely switching image digests.

Use the controlled upgrade and isolated recovery helpers below. CI covers synthetic migration upgrades, a historical installer-schema password migration fixture and real grid GPS poster rendering on both supported engine configurations. Registry-backed release and target-host validation remain separate requirements. The Compose wrapper itself is not a deployment orchestrator. No production deployment is authorized by the presence of a bundle.

## Cold system backup

The backup helper requires Bash, GNU coreutils, GNU tar and util-linux flock on the host. Use a private, persistent backup directory (mode 0700, owned by the operator), outside the release. Use the same backup directory for every maintenance operation for this project. The lock prevents concurrent cooperating backup invocations on this host; it does not prevent independent Compose commands, external writers, other hosts or direct volume access. Arrange an exclusive maintenance window, disable automated restarts and stop external writers before proceeding.

Use the currently installed release, not the candidate upgrade. Preserve the private configuration and previous release separately in secure storage. Set the project name to the actual existing Compose project. Stop all application services first (allow enough time for workers to finish), then stop MariaDB and Redis cleanly. Do not remove containers or volumes:

```bash
project=runalyze-prod
mkdir -m 700 /srv/runalyze/backups
./compose.sh ../runalyze-prod.env --project-name "$project" --profile garmin stop -t 120 app worker-backup worker-poster worker-garmin
./compose.sh ../runalyze-prod.env --project-name "$project" stop -t 120 db redis
./backup.sh ../runalyze-prod.env "$project" /srv/runalyze/backups
```

Omit an absent Garmin service from the stop command if the Compose provider requires it. The backup requires existing app, volume-init, database and Redis containers and the normal named-volume attachments. It rejects missing volumes, running services, other running container mounts, unsuccessful database/Redis shutdown and mismatching installed application images. The helper archives all seven volumes, preserving numeric ownership, modes, ACLs and extended attributes supported by GNU tar. It runs the existing app image with a read-only volume mount, no network and limited capabilities. No restore, startup, migration or volume deletion is performed. Keep services stopped until the backup is complete. If backup fails, investigate before any upgrade.

The successful backup directory contains seven compressed tar archives, SHA-256 checksums, project and service image identity metadata, repository digests when available, the release image manifest, release.env and standalone Compose file. Private environment files and passwords are not copied as separate files, but application volumes and database files can themselves contain personal data, sessions, tokens or secrets. Treat the entire backup as sensitive, use encrypted storage and an appropriate off-host retention policy. Copy the completed backup and verify it independently with `sha256sum --strict --check SHA256SUMS`. The checksums and readable archive listings are not evidence of a successful restore.

This is a physical cold backup, not a portable SQL dump. Restore requires compatible MariaDB/Redis images, storage driver and UID/GID mappings, including rootless user namespaces. Keep the actual service image digests and access to those images; image IDs alone cannot retrieve missing images. Validate recovery using disposable volumes before relying on it for schema-changing upgrades. Cold backup, isolated restore and controlled upgrade are exercised in disposable Docker Compose projects. Crash or power-loss durability and recovery of a historical production backup are not established by these tests.


## Non-destructive recovery

Use a verified backup and the exact release from which it was taken. Keep the original project and all its volumes intact. The recovery helper also requires Python 3 on the host for archive member validation. Use the same container engine, storage and user namespace/UID/GID mapping as the backup. The original app/worker digest references and the exact MariaDB and Redis images must already be available locally; restore refuses mismatching image IDs, including datastore image mismatches. Retain the original pinned image references and access to their contents. Never change a database server version as part of physical restore.

Use a separate private configuration with the original database credentials and app secret, a different loopback port and an isolated public origin if testing alongside the original project. Disable any outgoing mail or external integration effects in a recovery test. Select an entirely new project ending in -recovery or -recovery-<identifier>. It must have no existing project containers or named volumes. Keep exclusive access to the engine during recovery; the shared backup-directory lock is cooperative, not a global engine lock.

```bash
./restore.sh ../recovery.env /srv/runalyze/backups/<backup-directory> runalyze-prod-recovery --confirm-new-volumes
```

All backup checksums, expected files, release metadata, image IDs and archive member paths/types are checked before creating any volume. Extraction restores numeric ownership, modes, ACLs and supported extended attributes into new empty volumes using restricted, networkless containers. Existing volumes are never overwritten or deleted. If extraction fails, the new volumes remain for inspection; do not start an incomplete recovery or retry in that project. Use a new project after investigating. The helper does not start services or modify the original project.

After successful extraction, start the recovery database and Redis with local images only, then use the normal schema check and application dependency gates. Do not run install or migrate against the recovered data as part of testing the original release.

```bash
recovery=(./compose.sh ../recovery.env --project-name runalyze-prod-recovery)
"${recovery[@]}" up -d --no-build --pull never --wait --wait-timeout 180 db redis
"${recovery[@]}" up -d --no-build --pull never --wait --wait-timeout 180 app worker-backup worker-poster
"${recovery[@]}" ps -a
```

Verify database records, Redis state, application files, schema status, app health and representative functions. Start workers only in a controlled environment where their effects are safe; enable Garmin only when required. An explicit traffic switch, live rollback and historical schema migration are separate operations. Disposable Docker integration tests exercise isolated recovery; registry-backed and real-host validation remain required.


## Controlled application upgrade

Use the candidate release's deploy.sh with the currently installed, verified release directory, the unchanged private environment file, the existing project name and the stable private backup directory. Both release bundles must have the same Compose topology and repository. All existing services except optional Garmin must be running; Garmin, if present, must be running. Both releases' images must be available as required by preflight. The helper downloads only the four candidate application images and verifies their IDs against the candidate manifest. It never pulls MariaDB or Redis, and requires their pinned references to resolve to the original running image IDs.

```bash
./deploy.sh /srv/runalyze/releases/current-release /srv/runalyze/runalyze-prod.env runalyze-prod /srv/runalyze/backups --confirm-upgrade
```

Arrange an exclusive maintenance window, disable automated restarts, stop external writers and remove public traffic before the command. Do not edit the private environment or release files during deployment. A cooperative host-local lock covers preflight, writer shutdown, clean datastore shutdown, cold backup, datastore restart, volume initialization, explicit migration, schema check, dependency gate refresh and application health verification. The existing datastore containers are retained. The helper stops application writers on a failure after maintenance starts, records the failed stage and retains the backup. It never automatically deletes volumes or restarts an older application against a possibly migrated schema. Review the journal and recover in a new project if needed; do not blindly retry. Inspect external HTTPS, sessions, representative application functions and worker behavior before restoring traffic.

This initial implementation is for existing installations only, with unchanged Compose topology, database/Redis images and private configuration. Infrastructure or database server upgrades require a separate reviewed procedure. Changing a datastore digest (including a tag-to-digest transition) changes the Compose file and is deliberately refused by deploy.sh; do not bypass the topology or image identity checks. Docker Compose is exercised in actual two-release integration tests with synthetic Doctrine migrations. A separate historical installer-schema fixture validates the November 2026 password migration on Docker; it does not establish upgrade compatibility from every older release or recovery of an actual historical backup. Real deployment is not enabled by this helper.


### Graceful shutdown requirement

Messenger worker images include PCNTL so Symfony can handle SIGTERM and finish the current message before exiting. Keep the existing 120-second deployment stop timeout; if a task cannot finish within it, investigate its runtime and outstanding queue work before retrying. A successful Compose stop alone does not establish a clean shutdown. The upgrade helper requires exit status zero for every application writer before stopping the datastores, and the cold backup helper refuses unclean exits. An existing installation using older images without signal handling may need an explicitly reviewed maintenance procedure before its first upgrade. Do not bypass these checks or automatically restart the application against an uncertain schema.


### Worker readiness

The three production worker images provide an inherited image healthcheck. The production-only Messenger listener records readiness in container-local `/tmp` after a receive-loop event or a message received event. The probe requires the current PID 1 to be a Messenger consumer with a SIGTERM handler and the readiness marker. The entrypoint removes any previous marker on startup. The deployment helper waits for healthy application and enabled worker containers and checks their actual health states before recording completion. No Compose topology change is required. This is a startup/readiness probe, not a continuous queue-connectivity check or a watchdog for an indefinitely blocked handler; it does not consume messages, restart unhealthy containers, or require a full Symfony kernel boot per probe. Long-running messages can remain healthy while processing.
