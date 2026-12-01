# RUNALYZE standalone release

This bundle contains the exact four application image digest references verified by the publishing workflow. It requires a compatible Docker Compose v2 or Podman Compose provider, Bash, GNU coreutils, persistent container storage and access to GHCR. No source checkout, Composer, PHP or local application build is required. The initial release platform is linux/amd64. MariaDB and Redis still use upstream version tags.

## Verify and configure

Verify the archive against the adjacent .sha256 file obtained from the trusted workflow artifact before extracting it. Then run `sha256sum --strict --check SHA256SUMS` inside the extracted directory before executing its scripts. Checksums detect corruption, not malicious replacement of the bundle; obtain artifacts from a trusted repository and successful authorized workflow run. This is not a signed attestation.

Create a private configuration outside the extracted release directory:

```sh
umask 077
cp -n .env.compose.prod.example ../runalyze-prod.env
chmod 600 ../runalyze-prod.env
```

Set independent random values for the application secret, database password and database root password, and set the external HTTPS origin. Configure the exact trusted reverse proxy addresses, mail settings and registration policy as appropriate. Do not put image references in this private file. The immutable release references come from release.env. Keep the private file and backups across releases; never commit them or include them in a release artifact.

Authenticate to GHCR using read-only package access if required. The wrapper uses explicit Compose and environment files and checks bundle integrity on every invocation. Use the same Compose project name across updates. Avoid inherited PROD_* or COMPOSE_* variables; host environment values take precedence over interpolation files. The wrapper rejects inherited application image references. Do not bypass these safeguards or manually modify bundle files.

## Fresh installation only

The following commands are for a new empty database, not an upgrade. Ensure the project and volumes are new and the app and all workers are stopped. Use the optional Garmin profile only when needed.

```sh
./compose.sh ../runalyze-prod.env config --quiet
./compose.sh ../runalyze-prod.env --profile garmin pull
./compose.sh ../runalyze-prod.env up -d --wait --wait-timeout 180 db redis
./compose.sh ../runalyze-prod.env run --rm --no-deps --pull never volume-init
./compose.sh ../runalyze-prod.env run --rm --no-deps --pull never database-check bash docker/prepare-production-database.sh install
./compose.sh ../runalyze-prod.env up -d --no-build --pull never
./compose.sh ../runalyze-prod.env ps -a
```

Stop if any command fails. Verify volume-init and database-check exited successfully, app health and worker startup, HTTPS proxy configuration and representative application functions before exposing the service. For rootless Podman use RUNALYZE_CONTAINER_ENGINE=podman and a provider supporting multiple --env-file flags and the required Compose features. Compatibility must be verified before use; Docker-specific wait flags may require an explicit readiness check instead.

## Existing installations

Do not use the empty-database installer on an existing database. Retain the previous bundle and private configuration, stop all app and worker containers including Garmin, take consistent database and persistent-volume backups, and validate restore and migration on a disposable copy first. The database maintenance command supports an explicit migrate action, not an automatic migration at application startup. Never delete persistent volumes automatically. A schema-changing upgrade may require restoration of the matching backup rather than merely switching image digests.

Controlled deployment and rollback automation, historical migration, real GPS poster rendering and target-host validation remain separate release requirements. This wrapper is a Compose invocation helper, not a deployment orchestrator. No production deployment is authorized by the presence of a bundle.
