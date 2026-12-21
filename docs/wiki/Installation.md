# Install RUNALYZE with Docker Compose

**Release status** — [#448](https://github.com/lowtower/Runalyze/issues/448) tracks the first authorized publication and [#716](https://github.com/lowtower/Runalyze/issues/716) tracks installation testing. If no approved bundle is available, stop here. For local evaluation use the [development guide](Development.md).

## 1. Prepare the host

Use Linux on amd64, Docker Engine with Compose v2, persistent storage, Bash, GNU coreutils, tar, jq, a current GitHub CLI and access to GitHub Container Registry (GHCR). Arrange an HTTPS reverse proxy pointing to `127.0.0.1:8080` on the host. You can leave [optional provider keys](Configuration.md) empty. Git, PHP, Composer and local image builds are unnecessary.

## 2. Obtain and verify the release

Download the release artifact from the approved successful [main workflow run](https://github.com/lowtower/Runalyze/actions/workflows/ci.yml?query=branch%3Amain). Obtain the approved full commit independently. Follow [Verify and configure](https://github.com/lowtower/Runalyze/blob/develop/docker/release/README.md#verify-and-configure) at that revision to verify the archive and checksum attestations **before extraction**. Extract into a fresh directory, check the internal checksums and verify all four image attestations. Stop on any failure. Sign in to GHCR with read-only package access if required.

The [complete Compose example](../../docker-compose.prod.yaml) shows the services. Run the copy supplied in your verified bundle using `compose.sh`. Keep its `release.env` and Compose file unchanged. Never combine them with development Compose files.

## 3. Configure the instance

From the verified release directory, create the private file once. Keep it outside the bundle.

```sh
umask 077
cp -n .env.compose.prod.example ../runalyze-prod.env
chmod 600 ../runalyze-prod.env
```

Edit `../runalyze-prod.env` before starting.

| Setting | What to enter |
| --- | --- |
| `PROD_APP_SECRET`, `PROD_DATABASE_PASSWORD`, `PROD_DB_ROOT_PASSWORD` | Generate a different random value for each, for example by running `openssl rand -hex 32` three times. |
| `PROD_PUBLIC_URL` | Your external HTTPS origin, for example `https://training.example.org`. |
| `PROD_TRUSTED_PROXIES` | Exact proxy IP addresses as seen by the app, separated by commas. |
| `PROD_MAILER_DSN`, `PROD_MAIL_SENDER` | Working SMTP settings and sender address for activation. The default mail transport discards messages. |
| `PROD_USER_CAN_REGISTER` | Defaults to `false`. Restrict access at the proxy before temporarily setting this to `true` for the first account. |

## 4. Start with an empty database

Use a **new project with empty volumes**. For existing data follow [Updating](Updating.md). Run each command separately and stop on error. The pull includes the optional Garmin image. The final start leaves that profile off.

```sh
./compose.sh ../runalyze-prod.env config --quiet
./compose.sh ../runalyze-prod.env --profile garmin pull
./compose.sh ../runalyze-prod.env up -d --wait --wait-timeout 180 db redis
./compose.sh ../runalyze-prod.env run --rm --no-deps --pull never volume-init
./compose.sh ../runalyze-prod.env run --rm --no-deps --pull never database-check bash docker/prepare-production-database.sh install
./compose.sh ../runalyze-prod.env up -d --no-build --pull never
./compose.sh ../runalyze-prod.env ps -a
```

Check that `volume-init` and `database-check` exited with code 0 and the app and workers are healthy. Open the configured HTTPS address, register, activate by email and sign in. For a private instance set `PROD_USER_CAN_REGISTER=false` again and rerun `./compose.sh ../runalyze-prod.env up -d --no-build --pull never`. Verify registration is closed before relaxing proxy restrictions.

Import a sample activity and test a [backup and recovery](Backup-and-Restore.md) before relying on the installation.
