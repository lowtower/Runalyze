# Development environment configuration

The default Compose files are for development. They mount the checkout into the app and all workers. Only the app service builds the shared `localhost/runalyze-full:dev` image; the workers reuse it without pulling or building it. The explicit local registry prefix prevents accidental lookup of the development image on a public registry.

Build the image before the first startup and after changing build inputs (including Composer dependencies):

```sh
docker compose build app
docker compose up -d --no-build
```

Run the startup command only if the build succeeds. Use `--profile garmin` before `up` to include the optional Garmin worker. Starting an individual worker also requires the shared image to exist locally. The explicit two-step workflow avoids relying on provider-specific ordering of builds and image resolution.

Existing local Docker images with the old unqualified tag may remain until removed manually; do not prune persistent volumes. The image contents and the four specialized production targets are unchanged.

## Branch and release workflow

`develop` is the integration branch and intended repository default. `main` is the stable release branch. Start feature and fix branches from `develop` and open pull requests against it. Promote a tested development revision through a release pull request from `develop` to `main`. For an urgent production fix, branch from `main`, merge through a pull request into `main`, then merge the resulting `main` back into `develop` through a pull request. Preserve shared branch history; do not force-push either permanent branch. Prefer merge commits for promotion and back-merges so the common history is retained.

CI runs on pushes to both permanent branches and on pull requests (including temporary stacked branches). The PHPUnit job builds the shared `app-runtime` target with `APP_ENV=dev` (PHP, system libraries, PHP configuration and the Composer executable only; no application sources or installed Composer packages) and uses it for both the PR revision and its exact base revision, with separate checkout mounts and container-local SQLite databases. MariaDB and Redis remain disposable GitHub Actions services. The CLI test container bypasses the web entrypoint and explicitly installs each revision's Composer dependencies and prepares the test databases before PHPUnit. This avoids installing SpatiaLite and the MariaDB client from the Ubuntu runner's package sources. The coverage gate restores the exact base commit's coverage only when the runtime fingerprint matches and the PHPUnit configuration is unchanged. Pushes to `main` and `develop` save coverage under `coverage-container-v3-<runtime-fingerprint>-<commit-sha>`. The v3 fingerprint includes PHP and extension versions, selected runtime libraries, PHP configuration, service image IDs and the PHPUnit job execution contract, not the application image ID, host kernel or unrelated CI jobs. Component diagnostics are logged separately. Cache misses or changes to PHPUnit configuration trigger a fresh base measurement in the same built image. The former host-runtime cache is never reused. Coverage artifacts remain available. A reusable immutable CI runtime image can be evaluated as part of #448. Existing static analysis, dependency audits and production image smoke tests remain required validation. After #493, production image jobs run on main pushes, PRs targeting main, PRs labeled `ci:images`, and manual CI dispatches. Apply `ci:images` to production-relevant develop PRs; skipped checks are not production qualification evidence.

Repository administrators should set `develop` as the default branch and enable rulesets for `main` and `develop` requiring pull requests, resolved conversations, successful required CI checks, and blocking force pushes and deletion. For a single maintainer, do not require an independent reviewer unless one is available. Configure the required checks only after the workflow has run successfully on the new targets. The conditional coverage-comment job is informational; the actual coverage gate runs in PHPUnit. Dependabot version updates follow the default branch; keep security updates enabled and review their target branches separately. No production publishing or deployment is enabled by this branch policy. The release pipeline is tracked in #448.

## Compose configuration

Compose reads the shell environment and, by default, the project root `.env` for interpolation. Only variables explicitly mapped in the Compose configuration are passed to containers. Shell variables take precedence over values in the interpolation file.

Use an optional, untracked `.env.compose.local` for local infrastructure overrides. For example:

```dotenv
APP_PORT=8080
DB_PORT=3307
DATABASE_NAME=runalyze
DATABASE_USER=runalyze
DATABASE_PASSWORD=replace-with-local-password
DB_ROOT_PASSWORD=replace-with-local-root-password
```

Use the same file when creating or recreating the stack:

```sh
docker compose --env-file .env.compose.local up -d
```

The explicit env file replaces Compose's default interpolation file; the Compose configuration supplies defaults for omitted variables. Alternatively, export the infrastructure variables in the shell before invoking Compose.

The app, workers, MariaDB and phpMyAdmin use the same interpolated database credentials. `DATABASE_HOST=db` and `DATABASE_PORT=3306` are fixed inside the development network. `DB_PORT` is only the published host port. Changing MariaDB initialization variables does not change existing database accounts in an initialized volume; update those accounts separately before changing credentials.

Migrate old Compose overrides `DB_NAME`, `DB_USER` and `DB_PASSWORD` to `DATABASE_NAME`, `DATABASE_USER` and `DATABASE_PASSWORD`. Do not put Compose database credential overrides solely in Symfony's local Dotenv files. Doctrine reads the individual `DATABASE_*` settings directly; a database connection URL is not used.

## Published development ports

Published ports bind to IPv4 loopback by default. This prevents accidental exposure of development services to the local network while preserving access from the host.

| Service | Bind address variable | Default host port |
| --- | --- | --- |
| App | `APP_BIND_ADDRESS` | 8080 |
| MariaDB | `DB_BIND_ADDRESS` | 3307 |
| phpMyAdmin | `PMA_BIND_ADDRESS` | 8081 |
| MailHog SMTP | `MAILHOG_SMTP_BIND_ADDRESS` | 1025 |
| MailHog UI | `MAILHOG_UI_BIND_ADDRESS` | 8025 |

All five bind address variables default to `127.0.0.1`. To allow access to the app from another device, set `APP_BIND_ADDRESS` to an appropriate host interface IPv4 address in `.env.compose.local` and recreate the containers. Setting it to `0.0.0.0` exposes the app on all IPv4 interfaces; only do so intentionally on a trusted network. Keep the database and development tools on loopback unless remote access is specifically needed. These settings do not affect inter-container networking.

## PHP configuration

Both PHP image families install the shared `docker/php/runalyze.ini` and exactly one environment override in the PHP configuration scan directory. Builds with `APP_ENV=dev` use `runalyze-dev.ini`; other builds use `runalyze-prod.ini`.

Development displays PHP errors and checks OPcache timestamps so source edits are visible. Production logs errors without displaying them, disables PHP version exposure through PHP's own response header and disables OPcache timestamp validation. Shared resource limits, timezone and SQLite extension settings remain unchanged.

PHP configuration is selected at build time, not by changing the runtime `APP_ENV`. Only `dev` and `prod` are supported image build environments. The entrypoint compares the runtime environment to a marker stored in `/usr/local/etc/runalyze-build-env`; mismatches and missing markers require rebuilding the image. Symfony `test` and `test_empty` remain available for console and PHPUnit commands in the development container. Deploy production code changes through new images and container recreation; production is not intended for live source edits. HTTP server hardening remains separate.

Production app and worker containers require the following real runtime environment variables before initialization: `APP_ENV=prod`, `APP_DEBUG=0`, `APP_SECRET` (unique, at least 32 characters, not the committed development secret) and `DATABASE_PASSWORD` (at least 16 characters, distinct from the secret, not a known default such as `runalyze`, `root` or `password`), `UPDATE_DISABLED=yes` and `MAIL_LOCALDOMAIN` (the external HTTPS origin). Generate independent random credentials, for example with `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`. Supply secrets through the deployment environment, never build arguments, committed Dotenv files or command-line literals. Production Compose maps these variables from its dedicated production environment file. The checks reject known unsafe defaults but do not measure password entropy. They apply to normal container startup through the entrypoint, not arbitrary commands that bypass it.

## Runtime directory permissions

The development application entrypoint grants shared write permissions to `data/` and `var/` only. It no longer recursively changes ownership, modes or ACLs of the entire web root. The remaining `data/` and `var/` permissions are intentionally retained for compatibility with the legacy file cache, downloads, imports, backups and Symfony runtime files.

The checkout is still a development bind mount, not a read-only production image. Existing checkouts may retain ownership or ACLs from previous versions of the entrypoint. This change does not automatically revoke those permissions or overwrite developer-specific permissions.

For an existing checkout, inspect the ownership, modes and ACLs of the web root and restore source-file permissions to the intended host developer account as appropriate. Do not recursively reset runtime data or delete legacy upload files without inspecting them. Check ownership inside the container before making any host-side corrections.

After recreating the app container, verify permissions from the perspective of the Apache user:

```sh
docker compose exec app runuser -u www-data -- test -w /var/www/html/var
docker compose exec app runuser -u www-data -- test -w /var/www/html/var/cache
docker compose exec app runuser -u www-data -- test -w /var/www/html/data/sessions
docker compose exec app runuser -u www-data -- test ! -w /var/www/html/public
docker compose exec app runuser -u www-data -- test ! -w /var/www/html/public/index.php
```

All commands should succeed (exit status zero). If the last two checks fail, inspect existing source-file permissions and ACLs before proceeding. The frontend build and developer CLI commands may still write generated assets using their own user identity.

See the [frontend build documentation](../docs/frontend-build.md) for rebuilding committed Vite assets and restoring tracked vendor files.

## Production image tools

The `full` image target is development-only. Production builds use `app`, `worker`, `worker-poster` or `worker-garmin`. Both PHP image families still use Composer and Git at build time because several dependencies are installed from Git repositories. After production autoload generation, the build removes Composer, Git, the extension-installer executable, Composer caches and Git metadata in `vendor/`. The build fails if any of the three build-tool commands is still available. Editors, ACL tooling and interactive shell customizations are installed/configured only in the development app.

Archive utilities and other existing runtime tools are retained for legacy imports, exports and worker functionality. Production cleanup explicitly purges the inherited PHP compilation toolchain and Linux/libc development headers after extension compilation; it does not run apt autoremove. The installed libzstd1 is upgraded from the configured Debian repositories and must meet the fixed version identified by Trivy (1.5.7+dfsg-1+deb13u1 or later). Production smoke tests check package absence and the fixed library version. Development images retain the toolchain. Python worker dependency consistency is checked with pip check before removing pip from the production virtual environments. pip 26.3 vendors parts of setuptools 70.3.0; removing pip removes that runtime component rather than suppressing its advisory. The development full target retains pip. Production builds also purge Debian's virtual-environment creation packages and bootstrap wheels after creating and upgrading the shared virtual environment, before installing the worker-specific dependencies. The existing virtual environment, Python interpreter and runtime libraries remain installed; no apt autoremove is used. Smoke tests check that the bootstrap packages are absent, the virtual environment remains active, TLS trust and compression work, and worker modules still import. Development keeps the bootstrap packages. Earlier image layers may still contain pip. This is a runtime filesystem cleanup, not a fully isolated builder stage: earlier image layers can still contain build-tool files. Do not treat it as a secret-removal mechanism or claim a reduced compressed image size without measuring it. Production image builds and runtime verification follow separately.

## Production filesystem and worker identity

Production builds prepare the runtime directories and make application source and Composer dependencies root-owned and non-writable by the application user. Only the existing runtime roots `data/` and `var/` are owned by `www-data`. The legacy application cache uses `var/cache/legacy`; Symfony's FilesystemAdapter stores its entries in a dedicated `legacy` subdirectory of that path. Static files inside the writable `data/` root are not individually protected against writes by the application user yet.

Production startup never recursively changes permissions or creates missing runtime directories. It checks access to the prepared directories as `www-data` and fails if a deployment volume is not provisioned. The app keeps the normal root Apache supervisor; Apache request processes use `www-data`. Production worker commands are executed as `www-data` with `no_new_privs` (using `setpriv`); an already unprivileged container must use the same user. Workers use `var/` as their home directory. Production startup uses umask 0027.

Do not bind-mount a writable source checkout in production. Provision any mounted runtime volumes for the image's application UID/GID before starting services. The final volume initialization and container restrictions belong to the deployment configuration. Development permissions and worker execution are unchanged.

## Entrypoint dependencies

Only the development app (`APP_ENV=dev`) may install missing Composer dependencies at startup. Other environments fail immediately when `vendor/autoload.php` is missing, for both app and worker roles. Build images with their dependencies instead of downloading them during startup. The existing development fallback is retained for the shared vendor volume.

The image installs a dispatcher (`runalyze-entrypoint.sh`) alongside its common, development and non-development helper scripts. Development continues to use the setup lock, cache cleanup, readiness marker and startup downloads. Production startup requires preinstalled dependencies and preprovisioned writable runtime directories and never invokes the development lock, cache cleanup, Composer or download scripts. Neither production role recursively changes permissions. Worker image targets default to `ENTRYPOINT_ROLE=worker`. Database readiness and runtime data provisioning must be handled by the deployment, not by the production worker waiting for the app. Production volume initialization and data provisioning remain follow-up work.

## Production image verification

CI builds all four production image targets and runs `tests/shell/production-image-test.sh` against each image, using synthetic runtime credentials and no network or source mounts during container checks. It verifies startup rejection for unsafe configuration and missing runtime directories, PHP settings, absence of development tools, source ownership, writable runtime paths, worker identity and no_new_privs. The app also checks Apache configuration; specialized workers check their Python packages and the poster converter.

To reproduce with Docker, provision external data as described below, then run:

```sh
for target in app worker worker-poster worker-garmin; do
    bash tests/shell/production-image-test.sh "$target"
done
```

The image tests now also boot the production kernel, exercise database maintenance against MariaDB, and check the standalone Compose startup dependency graph with real MariaDB, Redis and Apache containers. Full HTTP, TLS and queue smoke tests remain separate.

## External runtime data

Production startup does not fetch external data. Prepare the required files explicitly in a controlled checkout before building any production image target. The provisioning commands require Bash, curl and the sqlite3 CLI:

```sh
composer download:timezone-database
composer download:disposable-domains-list
```

The timezone download reuses an existing nonempty SQLite database only if its integrity and required `tz_world` data pass validation. To replace a valid database, provision a new copy in a separate checkout or staging directory and verify it before deployment. The domain-list command explicitly refreshes the list. Both commands download to a temporary file in the destination directory, validate the result and atomically replace the destination only on success. A failed download returns a nonzero exit status and leaves the existing file unchanged. Development startup logs a warning and continues if either operation fails.

Production builds require nonempty `data/timezone.sqlite` and `data/email/disposable-domains.txt` in the build context. These data files must remain available at runtime, including when a volume masks the image's `data/` directory. Do not mount an empty data directory without provisioning these files. The production Compose volume initializer seeds these files before application startup. Rebuild and redeploy to roll out an updated data snapshot; do not rely on startup network requests. The upstream URLs are not immutable or cryptographically pinned; record and review the data snapshot/checksums when preparing a production release.

## Restart behavior

The development app entrypoint clears only `data/cache/` and `var/cache/` during startup. Application logs in `var/log/` and session files in `data/sessions/` (Symfony's configured session path) and `var/sessions/` are no longer deleted by startup cleanup.

The development bind mount keeps these directories across restarts and container recreation as long as the checkout and its runtime files are retained. Symfony/PHP session expiry, cookie settings, application secret changes, Monolog log rotation and explicit maintenance commands still apply. The test database service remains temporary. Container-local Apache logs are not covered by this guarantee.

To clear Symfony caches explicitly, use the appropriate environment, for example:

```sh
docker compose exec app php bin/console cache:clear --env=dev
```

## Docker build context

The root `.dockerignore` excludes runtime files (activity imports, backups, generated posters, SRTM downloads, caches, sessions, views and uploads) and local configuration or credentials (local Dotenv files including compiled `.env.local.php`, legacy local configuration, Symfony private decryption keys and Composer `auth.json`).

Static application data remains in the build context; the entire `data/` directory is not excluded. These rules apply to image builds, not the development source bind mount. The bind mount still makes local runtime data and configuration available to the running development containers. They do not remove data from previously built images or build caches. If an earlier image may contain sensitive local data, do not distribute it and review existing images and build caches separately.

Keep new local runtime paths and secret files covered by the ignore rules. Do not rely on `.dockerignore` to protect secrets stored in arbitrary filenames.

## Symfony configuration

The committed `.env` contains development defaults. `.env.dist` is a reference for non-development configuration, not a complete production deployment. Supply a unique application secret and database password for production; do not copy development credentials.

Symfony reads Dotenv files directly from the mounted checkout. Compose no longer injects the entire `.env.local` as real environment variables. A local file is not required for startup.

Symfony's usual precedence is `.env`, `.env.local`, `.env.<environment>`, then `.env.<environment>.local`, with real environment variables taking precedence. The standard test environment skips `.env.local`. For development-specific overrides, prefer `.env.dev.local`, especially for `APP_SECRET` and `APP_DEBUG` because `.env.dev` defines those defaults.

For example, in `.env.dev.local`:

```dotenv
MAILER_DSN=smtp://mailhog:1025
REDIS_URL=redis://redis:6379
MAIL_LOCALDOMAIN=http://localhost:8080
```

For authenticated SMTP, use a DSN such as `smtps://username:password@smtp.example.com:465` with URL-encoded credentials. Do not commit credentials.

Variables explicitly injected by Compose (including database credentials, test database connection settings, APP_ENV and role-specific Python paths) cannot be overridden through Symfony Dotenv. Configure infrastructure variables through Compose instead. Settings consumed directly by shell scripts must also be provided explicitly to those scripts or containers; Symfony Dotenv is not a shell environment file.

The test setup script defaults to the dedicated `db-test` service, never to `db`. It recreates the two configured test databases. For tests outside Compose, explicitly set `DB_TEST_HOST` and `DB_TEST_PORT` in the shell, along with any custom test database names and credentials. Use the same values for setup and PHPUnit. Never point test setup at a production database server. Both test environments disable mail and live Overpass requests by default. PHPUnit also sets its own application environment and mail transport. The local Compose and Symfony files are excluded from Git and the image build context.

### Shared request limits

All web replicas of one installation must share the same Redis database through `REDIS_URL`. The three limiter pools use stable, environment-specific namespaces. Use separate Redis databases for independent installations and for automated tests. Keep sessions available across requests, for example through sticky routing when using local session files. Password changes require the same session that rendered the current recovery link's form.

The existing sliding windows have the following defaults. Set positive integers in the PHP process environment to tune the counts. The standalone production Compose file uses the defaults. An extra variable in the Compose interpolation file alone will not pass it to PHP.

| Variable | Default | Window | Key |
| --- | ---: | --- | --- |
| `REGISTRATION_IP_LIMIT` | 10 | 15 minutes | Client network |
| `PASSWORD_RECOVERY_IP_LIMIT` | 10 | 15 minutes | Client network |
| `PASSWORD_RECOVERY_ACCOUNT_LIMIT` | 3 | 1 hour | Account |
| `BACKUP_GENERATION_ACCOUNT_LIMIT` | 3 | 1 hour | Account |
| `POSTER_GENERATION_ACCOUNT_LIMIT` | 10 | 15 minutes | Account |

Registration and recovery count POSTs across all locales. Symfony resolves the client address using the [trusted proxy configuration](#https-reverse-proxy-and-public-url). Each IPv4 address and each IPv6 /64 has a separate quota. Exceeding the recovery account quota still returns the generic confirmation without sending another email. Other exhausted quotas return HTTP 429 with `Retry-After`. Backup and poster quotas apply only to eligible submissions.

Symfony Lock serializes updates to each counter through the same Redis server. Allow Redis scripting for these locks. A Redis outage can interrupt protected submissions. Clearing limiter pools or evicting their keys resets quotas. The initial switch from local counters starts fresh windows. Keep independent rate limiting at the reverse proxy for traffic spikes.

## Standalone production deployment

Use `docker-compose.prod.yaml` explicitly, never merge it with the development Compose files. The default project name is `runalyze-prod`; keep it distinct from development. It requires four explicit application image references and has no build directives, source/vendor bind mounts, no development tools, and no published database or Redis ports. The optional Garmin worker uses the `garmin` profile. Only the HTTP app port is published, on loopback by default for a host-side HTTPS reverse proxy. Choose a different local port if the development stack is already using 8080.

Create a private interpolation file from `.env.compose.prod.example`, then fill in the required values using independent randomly generated credentials. The example is not a deployable configuration.

```sh
umask 077
cp -n .env.compose.prod.example .env.compose.prod.local
chmod 600 .env.compose.prod.local
# Edit the file before running the configuration check.
docker compose --env-file .env.compose.prod.local -f docker-compose.prod.yaml config --quiet
```

Use the same explicit file and project name for every production command. Variables beginning with `PROD_` are intentionally separate from development defaults. Only mapped variables are injected into containers; the database root password is passed only to MariaDB. Compose interpolation uses the host environment first. Never publish resolved Compose configuration containing credentials. Environment variables remain visible to users who can inspect the containers. The local file is excluded by the existing `.env.*.local` rules.

The app and workers share a named data volume, with separate named var volumes to avoid sharing Symfony caches across containers. The legacy application cache retains this per-volume isolation: invalidation is visible to processes using the same cache directory, not to containers with different var volumes. Switching from Phpfastcache to the Symfony adapter causes a cold legacy cache; deploy all consumers together. After stopping the previous release, old disposable cache files in `var/cache/legacy` can be removed. Do not remove the data volume. Runtime restrictions, additional startup validation and reverse proxy configuration are described below. The volume-init service runs before the app and workers; it seeds their named volumes as described below. Validate the complete deployment on the target host before exposing it publicly; HTTP/TLS and queue smoke tests remain separate. Mail delivery is disabled until configured; registration and web setup/update are disabled by default.

### Production volume initialization

The one-shot `volume-init` service mounts all five application volumes at separate paths, with copy-up disabled on both initialization and application mounts. This makes the initializer the only source of initial volume contents. It uses the app image's unmasked `data/` and `var/` as the seed source. Empty volume roots are assigned to www-data; copying then runs as www-data. Existing populated volumes must already be writable by that user. The initializer never recursively changes permissions, deletes data, or overwrites existing files by default. An unexpected symlink or incompatible directory causes initialization to fail. The app and workers depend on successful volume initialization and database readiness, not on each other's startup. The optional Garmin var volume is prepared even when its profile is disabled.

For a new installation or maintenance after building the release images, explicitly stop the app and workers before re-running initialization. Do not initialize a volume concurrently with running application processes. For example, using the explicit production Compose file:

```sh
docker compose --env-file .env.compose.prod.local -f docker-compose.prod.yaml stop app worker-backup worker-poster
# Also stop worker-garmin if enabled.
docker compose --env-file .env.compose.prod.local -f docker-compose.prod.yaml run --rm --no-deps volume-init
```

The packaged timezone database and disposable domain list are copied when missing. Existing snapshots are retained by default; a warning identifies differences from the image. For an intentional refresh, back up the data volume, stop all application services, and run initialization with `PROD_REFRESH_PACKAGED_DATA=true` set in the shell. Only those two managed snapshot files are replaced atomically, one file at a time; other existing data remains unchanged. This is not a transaction across both files. The check requires readable, nonempty snapshots; it does not revalidate their content. Other packaged static files are only seeded when missing, so release-specific changes to existing static data need an explicit migration. No data downloads occur during volume initialization.

The Docker CI tests use fresh named volumes, seed fixtures, rerun initialization, refresh snapshots, verify user access and reject symlinks. Verify the Docker Compose version and these features on the deployment host.

### Production database installation and migration

The `database-check` service runs as www-data with the application database credentials, after volume initialization and MariaDB/Redis health checks. It is a startup gate, not an automatic migration job. It checks the required installer tables, Messenger table and Doctrine migration history using the existing Symfony console command. A new, partial or outdated schema blocks app and worker startup. It does not validate every column, index or constraint.

Use a dedicated empty database for a fresh installation. Choose an administrator username and email. Place the password in a private file that the install container can read as `www-data`. Mount it only for the one-shot installation. The administrator signs in with the normal login as soon as setup completes, including when public registration and mail delivery are disabled. After provisioning data and building the images, run:

```sh
docker compose --env-file .env.compose.prod.local -f docker-compose.prod.yaml up -d db redis
docker compose --env-file .env.compose.prod.local -f docker-compose.prod.yaml run --rm --no-deps volume-init
docker compose --env-file .env.compose.prod.local -f docker-compose.prod.yaml run --rm \
  -e RUNALYZE_ADMIN_USERNAME=operator -e RUNALYZE_ADMIN_EMAIL=operator@example.org \
  -v /absolute/path/to/admin-password:/run/secrets/runalyze_admin_password:ro \
  database-check bash docker/prepare-production-database.sh install
docker compose --env-file .env.compose.prod.local -f docker-compose.prod.yaml up -d
```

The install action validates the administrator credentials before preparing the schema. On an empty database, it imports the baseline SQL, records the migrations and configures Messenger. The same command can resume pending administrator setup after the schema has been prepared. The startup gate reports a pending first administrator until setup is complete. A repeated install after completion preserves the existing database and administrator credentials.

> [!CAUTION]
> **Create a full backup before every database migration, and check that you can restore it.**
>
> - MariaDB cannot roll back schema changes. If a migration stops halfway, only the backup brings the database back.
> - Some migrations are irreversible: `Version20260924120000`, `Version20261101120000` and `Version20261222120000`. After them, only the backup restores the previous state.
> - `--dry-run` is not a substitute. The data migrations of 2016 and 2017 write to the database even then.
> - The backup tool inside the application only exports the data of one account. It does not replace a full backup.

For upgrades, back up the database and application volumes, stop **all** application services and workers, build the release images, review pending migrations, provision volumes, then explicitly run:

```sh
docker compose --env-file .env.compose.prod.local -f docker-compose.prod.yaml run --rm database-check bash docker/prepare-production-database.sh migrate
```

Before the migration, while the application services are stopped and the database is still running, save the database with:

```sh
docker compose --env-file .env.compose.prod.local -f docker-compose.prod.yaml exec -T db \
  sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" exec mariadb-dump --no-tablespaces --single-transaction --user="$MARIADB_USER" "$MARIADB_DATABASE"' > runalyze-before-migration.sql
tail -n 1 runalyze-before-migration.sql
```

The last line of a complete dump starts with `-- Dump completed`. The dump only contains the database; back up the application volumes as well. Keep both outside the host together with the release they belong to. For the release bundle, use the [cold system backup](release/README.md#cold-system-backup) instead.

`Version20261222120000` checks the data first. It stops without changing anything if an account has several sports with the same internal sport, or if additional splits are not valid JSON, and names the affected entries. Correct them and run the migration again. With many activities it can take a while, because the `training` table is rebuilt.

The migrate action refuses missing or empty migration history; it uses Doctrine migrations, not schema:update or baseline SQL. Unregistered executed migration versions are rejected. The database user requires DDL privileges for these operations; a separate least-privilege migration account remains a possible improvement. Do not run installation/migration concurrently with other maintenance commands or live application processes. MariaDB DDL is not fully transactional: if installation or migration fails, inspect the database and restore the backup or repair explicitly rather than automatically retrying installation on a partially populated database. The web setup/update routes remain disabled. The default check service can be rerun before starting app/worker containers, but is not continuous schema monitoring.

CI tests the actual production app image against an isolated temporary MariaDB service: fresh database rejection by the gate, partial install rejection, explicit installation, repeated install rejection, migration of an already current schema, preservation of a fixture row and refusal of missing migration history. A real upgrade from an older supported release remains separate validation work. HTTP and representative queue integration are covered by the smoke checks below.

### Administrator access for existing installations

To grant administrator access to an existing activated account, give its username to the console command from the installation directory. For an existing Compose deployment with a running app:

```sh
docker compose --env-file .env.compose.prod.local -f docker-compose.prod.yaml exec --user www-data app \
  php bin/console --env=prod runalyze:admin:promote operator
```

On an installation that uses the browser installer, put a randomly generated setup key of at least 32 characters in a private file readable by PHP. Configure `UPDATE_DISABLED=no` and set `INSTALL_SETUP_SECRET_FILE` to that file in `.env.local`. Open `/install` and provide the setup key, username, email and password. Once setup completes, remove the key and switch `UPDATE_DISABLED` back to `yes`.

### Production runtime restrictions

Workers and database-check run as www-data with all Linux capabilities dropped, no-new-privileges, a read-only root filesystem and a writable /tmp tmpfs (nosuid,nodev). The data and per-service var named volumes remain writable. Volume initialization has a read-only root filesystem and only the five capabilities needed to provision ownership and drop privileges. The Apache app retains its root supervisor and default capability set, with no-new-privileges enabled; it is not yet a read-only-root container. MariaDB and Redis vendor entrypoints are unchanged.

The production entrypoint rejects short or default application database passwords, passwords equal to APP_SECRET, enabled web setup/update and public URLs that do not match the supported HTTPS origin syntax (hostname or IPv4, optional port and trailing slash; no subpath or IPv6 literal). This is a structural URL check, not a certificate or DNS check. Generate independent random credentials including the MariaDB root password; the application does not receive or validate the root password. Length and default checks are not entropy checks. The public URL is mapped from PROD_PUBLIC_URL; HTTPS must actually be provided by the external reverse proxy. Proxy trust, cookie configuration and HTTP integration are described below.

CI checks configuration rejection and runs kernel boot, named-volume initialization and MariaDB maintenance with the restricted runtime flags. Representative end-to-end message handling and Apache HTTP operation under the production restrictions are covered by the smoke checks below.

### HTTPS reverse proxy and public URL

Set `PROD_PUBLIC_URL` to the external HTTPS origin. Set `PROD_TRUSTED_PROXIES` to a comma-separated list of exact reverse proxy IP addresses as observed by the application container, with no spaces. IPv4 and IPv6 proxy addresses are supported; CIDRs, unspecified addresses and shortcuts such as REMOTE_ADDR are rejected. An empty list means no proxy is trusted. The actual source address can vary by network configuration; verify it on the target host rather than assuming a bridge address.

The production entrypoint exports Symfony's native SYMFONY_TRUSTED_HOSTS, SYMFONY_TRUSTED_PROXIES and SYMFONY_TRUSTED_HEADERS variables. The only allowed Host is derived from the configured public origin, and only X-Forwarded-For, X-Forwarded-Proto and X-Forwarded-Port are trusted from explicitly listed proxies. Forwarded Host is not trusted. Do not expose the backend directly to clients or place untrusted services behind an address that is configured as a trusted proxy.

Configure the external HTTPS proxy to preserve the public Host (including the public port if nonstandard), discard client-supplied forwarding headers, set X-Forwarded-For to the actual client address, X-Forwarded-Proto to https and X-Forwarded-Port to the public port. Forward to the loopback HTTP app port. TLS terminates at the external proxy; certificates and firewall rules must be managed there. The app health check uses the public Host header on loopback, not a forged forwarded header.

Symfony uses the public origin as the default URI for URL generation outside HTTP requests. Production session and remember-me cookies are always Secure and HttpOnly; SameSite remains Lax. Development and test retain their previous cookie defaults. Host/header settings derived by the entrypoint apply to normal container startup; arbitrary commands via docker exec do not necessarily inherit exports made by PID 1. Use the normal entrypoint for production maintenance (for example the documented Compose run database-check commands). Production entrypoint startup diagnostics go to stderr so structured command output (such as JSON) remains usable on stdout. Do not bypass it for serving HTTP.

The CI checks Symfony request interpretation for trusted IPv4 and IPv6 proxies, spoofed headers from untrusted clients, ignored forwarded Host, rejection of a wrong Host, an empty proxy list, public CLI routing and resolved cookie configuration in the real production app image. The isolated TLS proxy, HTTP cookie headers and representative queue integration are exercised by the smoke checks below. A real browser and the deployment's external proxy remain outside CI coverage.

### Registry release deployment and local builds

For a release, use the four complete GHCR digest references from the verified `images.json` manifest as `PROD_APP_IMAGE`, `PROD_BACKUP_IMAGE`, `PROD_POSTER_IMAGE`, and `PROD_GARMIN_IMAGE`. All four are required even when Garmin is disabled. The same app reference is used by the app, volume initializer and database check. Do not mix references from different releases. The standalone Compose file has no build directives or source mounts. It accepts arbitrary nonempty image references for isolated local tests; digest format and manifest consistency must be enforced by the subsequent release-bundle tooling, not by Compose interpolation alone. MariaDB and Redis use upstream tag-plus-digest references pinned in the production Compose file.

Registry deployment does not require the repository checkout or Composer. Authenticate to GHCR with read-only package access if required by package visibility. For example, from a directory containing the standalone Compose file and private interpolation file:

```bash
prod=(docker compose --env-file .env.compose.prod.local -f docker-compose.prod.yaml)
"${prod[@]}" config --quiet
"${prod[@]}" --profile garmin pull
"${prod[@]}" up -d --wait --wait-timeout 180 db redis
"${prod[@]}" run --rm --no-deps --pull never volume-init
# Fresh empty database only:
"${prod[@]}" run --rm --no-deps --pull never \
  -e RUNALYZE_ADMIN_USERNAME=operator -e RUNALYZE_ADMIN_EMAIL=operator@example.org \
  -v /absolute/path/to/admin-password:/run/secrets/runalyze_admin_password:ro \
  database-check bash docker/prepare-production-database.sh install
"${prod[@]}" up -d --no-build --pull never
"${prod[@]}" ps -a
```

Include the Garmin profile on startup when required. For an existing deployment, securely save the current release configuration, stop all app/worker containers (including Garmin), take consistent database and application volume backups, initialize the volumes, and run the explicit `migrate` action instead of `install`. Recreate containers only after maintenance succeeds. Verify the one-shot services and application health. Never run `down --volumes` or the test database setup script against a deployment. Rolling back application code alone may not undo schema changes; restore a matching tested backup when migrations are incompatible. Automated deployment, manifest validation and rollback orchestration are not implemented yet.

For isolated local production-image builds only, use a clean checkout, provision the managed data snapshots and verify the committed public assets:

```sh
bash bin/download-timezone-sqlite.sh
bash bin/download-disposable-email-domains.sh
sha256sum data/timezone.sqlite data/email/disposable-domains.txt
```

Use a separate private environment file for local testing, with synthetic credentials, a disposable project name and these local image references:

```dotenv
PROD_APP_IMAGE=localhost/runalyze-app:local-prod
PROD_BACKUP_IMAGE=localhost/runalyze-worker:local-prod
PROD_POSTER_IMAGE=localhost/runalyze-worker-poster:local-prod
PROD_GARMIN_IMAGE=localhost/runalyze-worker-garmin:local-prod
```

```bash
local_build=(docker compose --project-name runalyze-prod-local --env-file .env.compose.prod.local -f docker-compose.prod.yaml -f docker-compose.prod.build.yaml)
"${local_build[@]}" --profile garmin build app worker-backup worker-poster worker-garmin
```

Start the disposable local project using the same project name and environment file, but only the standalone Compose file and explicit `--no-build --pull never` after pulling db and redis. Follow the empty-database installation sequence above. The override is never part of a shipped release. Local tags must never be substituted for a verified registry digest in an actual deployment.

The CI startup test uses a unique disposable Compose project, synthetic credentials, an already built production app image, an ephemeral loopback port and fresh named volumes. It verifies the real Compose dependency gate on an empty database, explicit installation through `database-check`, successful recheck and release of the Apache app service, including runtime volume access. The test removes only its disposable project and volumes. The additional HTTP, TLS and worker checks are described below. A representative historical database upgrade still requires target-host validation.

### Production HTTP smoke checks

The existing isolated production Compose startup test also waits for the actual Apache healthcheck and exercises the published loopback HTTP port with the configured Host. It checks the anonymous redirect to the English login page, the rendered login form including CSRF field, absence of PHP/profiler headers, GET and POST rejection of all five setup/update routes, rejection of an unexpected Host and availability of the packaged CSS asset. These checks use the real production kernel and database, not the PHPUnit test environment. The HTTPS/session extension uses an isolated Python standard-library TLS proxy and a temporary certificate trusted explicitly by curl. It derives the exact proxy IP at runtime, checks spoofed forwarding headers, rejects cross-origin login with valid credentials, checks actual Secure/HttpOnly/SameSite cookie headers and verifies that the session alone survives app container replacement. Account creation uses the existing registration component through a test-only stdin script; neither the proxy nor fixture code is installed in production images. The test does not run a real browser or validate an operator's reverse proxy, public certificate or message processing. The existing test fixture is disposable and no actual deployment is used.

### Production worker smoke checks

The worker CI job loads the same app and worker images built once by the production build job for a separate disposable Compose project. The shared startup test has a `workers` mode: install the database, create a fixture account using the existing registration component, dispatch real backup and poster messages through Symfony's message bus, and start all three workers (including the optional Garmin profile) using their unmodified image commands. The test checks the actual queue assignments, unprivileged read-only runtimes, drained queues without failed messages, backup-ready and poster-no-data notifications, and a valid gzip backup containing the fixture sport, readable by the app from the shared data volume. It also checks poster temporary-file cleanup. The poster fixture deliberately has no GPS data; this is not a successful rendering test. Garmin is only checked as an idle consumer because no Garmin message handler is currently routed. Both handlers store their final output in shared data; intermediate poster JSON/SVG and Symfony caches stay in per-service var volumes. This does not constitute a complete audit of every shared application path.

The backup writer now uses a private, uniquely named temporary file in the backup destination directory rather than the immutable project root; completed archives are renamed in place and the temporary file is cleaned up on failure. Worker images include gettext for legacy translation calls. No application source bind mounts are needed.

### Retired public upload directory

The application no longer provisions or grants write permissions to `public/uploads`. An application-path grep supplied by the maintainer found only activity-upload cache/logging references and a bundled JavaScript match; the inspected local directory contained no files. The actual imports, backups and generated posters use the existing data and var runtime directories outside the document root.

The production Compose definition no longer mounts or initializes an uploads volume. Fresh images do not contain this directory, and the development entrypoint does not recreate it. The shared Apache virtual host explicitly denies the retired URL and filesystem path, including any leftover files in older development checkouts; .htaccess overrides are disabled there. The build-context exclusion is retained intentionally to avoid packaging legacy files. Tests check the absence of the directory in new production images, the reduced mount set, preservation of old files without granting new permissions, and HTTP rejection of the retired path.

No existing host directory or named volume is deleted automatically. For a deployment previously using the uploads volume, inspect and back up any contents before deciding whether to remove the now-unused volume manually. Do not remove other application volumes. If custom integrations actually require public uploads, review their storage and authorization design before restoring an upload feature.

### Dependency security audits

CI now audits the committed Composer lockfile twice (production-only and including development dependencies) and the npm lockfile including build dependencies. These checks do not install or update application packages or run package scripts. Composer reports abandoned packages for review without failing solely on abandonment; its vulnerability/policy failures remain blocking. npm fails for known advisories at any severity. JSON results are retained in the `dependency-audit-lockfiles` artifact. The existing Dependabot version update configuration remains unchanged.

The production worker image job also runs `bash tests/shell/production-python-audit.sh /path/to/report-directory` after building and testing both Python worker targets. It inventories each actual image by ID and exports all installed virtual-environment distributions using an isolated Python interpreter and `importlib.metadata` (including transitive dependencies and direct installation origins, without pip). The inventory rejects duplicate normalized names, unexpected pip installations, editable sources and malformed metadata. A separate disposable host virtual environment with pip-audit 2.10.1 checks those exact versions without resolving or installing them. Findings and audit errors fail CI; both worker reports are collected when an audit finds vulnerabilities. The JSON reports, full inventories and documented exclusions are available in `dependency-audit-python-workers`. The locally installed GpxTrackPoster fork is explicitly recorded as not covered by the PyPI advisory audit. Any unexpected direct URL or unpinned requirement fails inventory validation. Audit tooling is not added to runtime images.

These are known-advisory checks, not a source-code audit or complete software supply-chain attestation. The seven custom `runalyze/*` Composer package repositories and corresponding lockfile entries pin full Git commit SHAs. Version labels remain unchanged. To update a fork, review the target commit, update the package source reference in composer.json and regenerate the corresponding lockfile entry with Composer; verify the exact source reference and run full production image CI. Their source code is not reliably covered by public package advisory databases. Python runtime versions are pinned in `docker/python/poster.lock` and `docker/python/garmin.lock` using the audited inventories from CI 47313805096 (Python 3.13, linux/amd64). The build installs these exact versions without resolving dependencies, checks dependency consistency with `pip check`, and CI compares the actual installed inventory with the corresponding lock before auditing it. The development full image uses both locks. Update the locks deliberately from a resolved and audited candidate environment, keeping shared versions compatible. These are version locks, not wheel hashes: build isolation dependencies, artifact integrity and other architectures still require separate qualification. The local poster fork remains pinned through Composer and excluded only from the PyPI advisory lookup. In addition, base images, system packages, PHP extensions, manually vendored browser libraries, external data snapshots and GitHub Actions are outside the coverage of these three package audits. Python build dependencies and artifact hashes remain separate hardening tasks. The image/system-package scanner described below covers exact production images but does not replace source review. Do not treat an omitted or unknown package as verified safe. No advisory suppression is used.

#### Audit baseline (2026-12-01)

The [initial CI audit](https://github.com/lowtower/Runalyze/actions/runs/46620510848) reported twelve entries representing six distinct CVEs in pip 25.1.1 in each Python worker: CVE-2025-8869, CVE-2026-1703, CVE-2026-3219, CVE-2026-6357, CVE-2026-8643 and CVE-2026-13346. The shared Python worker stage now upgrades pip to at least 26.2 before installing application dependencies. The [verification run](https://github.com/lowtower/Runalyze/actions/runs/46622445219) for commit `4e5b4c4` installed pip 26.3 and reported no known vulnerabilities in either audited Python environment. Both Composer audits returned no advisories or abandoned packages; npm reported zero vulnerabilities. The coverage gate and all CI jobs passed. This is a point-in-time result for the audited versions, not a guarantee of future security. The exclusions described above still apply.

### Remaining release validation

The disposable CI checks cover fresh installation, startup gating, HTTP and fixture TLS/session behavior, restricted worker operation, representative backup processing and poster handling, including real grid GPS rendering on Docker. Before deploying to a real host, validate its Compose provider, actual proxy IP and TLS configuration, backup restoration and migration from the deployed database version using a disposable copy. Repeat representative GPS poster rendering and validate Garmin synchronization when a handler is available. The shared development `full` image poster dependency regression is tracked separately in [PR #447](https://github.com/lowtower/Runalyze/pull/447) and is not established by the production worker checks. No target-host deployment is implied by a green CI run.


## Production application source allowlist

The Dockerfile selects `sources-prod` or `sources-dev` using the existing `APP_ENV` build argument. All four production targets use the same explicitly copied tree. Only the development source stage uses the broad linked checkout copy; Composer manifests and the selected tree are copied into the application images with regular COPY instructions.

The production tree contains Symfony and legacy sources (`src`, `inc`, `plugins`, `lib`, `call`), migrations, templates, translations, committed public assets, the default `.env`, Composer/Symfony manifests, selected production-relevant configuration, the console and managed snapshot download scripts, and explicit production maintenance scripts. The two managed data snapshots must be present in the build context. Runtime directories are created by the existing permissions script; historical SRTM test fixtures and writable data are not packaged. Real secrets remain external.

Client-side source assets, local orchestration, test configuration, CI/deployment credentials such as `bin/deploy_rsa.enc`, and QA tools are excluded. When introducing a new runtime root path, configuration file, script or packaged dataset, update `sources-prod` and the production image checks together. Directory-level copies intentionally retain legacy resources within the listed runtime trees; `.dockerignore` remains a second filter. The production smoke tests verify boot, installation, HTTP and worker behavior without a source checkout, but do not cover every import format, plugin or real GPS poster rendering. Validate those features separately before release.


## GHCR publication of tested images

CI builds each production target once, saves two compressed Docker image archives (app and workers), and records image IDs and SHA-256 checksums. The existing app and worker smoke jobs download the exact artifact IDs from that build, verify checksums and loaded IDs, and perform the existing tests without rebuilding. Archives are retained for seven days; a release approval or retry after expiration requires a new complete CI run. The same app image is used by both smoke jobs.

Publishing is disabled by default. Before enabling it, configure the GitHub environment `release-publishing` with deployment branch restrictions to `main` only and a required reviewer where the repository plan supports this feature. Keep the existing protected branch rules. Verify package access and repository linkage; new package visibility must be reviewed by the maintainer. Only then set the repository Actions variable `GHCR_PUBLISH_ENABLED` to `true`. Remove or unset this variable to disable publication. A successful push CI on `main` (after promotion through a release PR) is the only publishing trigger; PRs and develop pushes cannot publish. The separate publishing job depends on the build, both Docker production test jobs, the production image security and SBOM job, QA, dependency audits and PHPUnit. Any failed or skipped required validation prevents publication. The publishing job has packages:write, contents:read, id-token:write and attestations:write; build and test jobs retain contents:read only. The separate manual archive attestation job has its own signing permissions. No PAT or deployment credentials are required.

The publishing job reloads the same artifact IDs, checks archive integrity and image identity, pushes the four images and pulls their digest references to compare configuration IDs with the tested images. No build occurs in this job. Names are `ghcr.io/<owner>/<repository>-app`, `-worker`, `-worker-poster`, and `-worker-garmin`. Tags use `sha-<commit>-run-<run-id>-<attempt>`; no floating latest tag is pushed. Tags are not inherently immutable; deploy by the recorded digest instead. The successful manifest artifact contains `images.json` with the commit, run, platform, tags, digest references and tested image IDs, plus its checksum. It is not a signed attestation. The initial workflow targets linux/amd64 only. A partial push can leave registry tags but produces no completed manifest; do not deploy such a set. The standalone production Compose file accepts the published digest references. The publishing job assembles a standalone release bundle after successful digest verification. Automatic deployment is not enabled.

The additional archive transfer consumes CI storage and time; monitor its cost before extending retention. Keep the two Docker production smoke job names, `Build production images` and `Production image security and SBOM` in the required checks for both branch rulesets. The publishing job is conditional and must not be required for PRs. The coverage-comment job is informational..


### First authorized GHCR publication checklist

Track evidence in #448. Publication is separate from deployment and must be explicitly authorized by the maintainer.

- [ ] Verify the repository default branch, main/develop rulesets and required checks, including production image security. Confirm the release candidate is tested on develop and promoted through a reviewed release PR.
- [ ] Configure the GitHub environment `release-publishing` for main only. Require an independent reviewer and prevent self-review if supported and a reviewer is available; otherwise record the actual protection limitations and obtain explicit maintainer approval before enabling the variable. Do not rely on an unconfigured environment as an approval gate.
- [ ] Review GHCR package ownership, repository Actions access and intended visibility for all four packages. Verify read access for the intended operator; use a read-only package credential for private images and do not store it in the bundle.
- [ ] Review the release candidate's exact image scan, SBOM and dependency audit artifacts. Confirm the GHCR vulnerability threshold passes before enabling publication. Review known audit exclusions, linux/amd64 compatibility, runtime data snapshots and signed provenance separately.
- [ ] Only after authorization, set repository Actions variable `GHCR_PUBLISH_ENABLED=true` before the intended main push. Review the exact main commit, successful prerequisite jobs and any environment approval request before allowing publication. Do not bypass failed validation.
- [ ] Verify the completed publication job and download both the manifest and release bundle artifacts for the same commit, run and attempt. Verify their checksums, four digest references and tested image IDs. Reject incomplete publication, even if some package tags exist. Archive the successful artifacts securely before their 90-day expiration.
- [ ] Disable the publication variable after the first qualification unless ongoing publishing has been separately approved. Confirm no live deployment was triggered.
- [ ] On an isolated linux/amd64 host with read access to GHCR, verify the extracted bundle, pull all four application digests and pinned datastores, and perform the bundled installation, backup and recovery procedures. Record engine/provider versions, image identities, UID/GID mappings, actual HTTPS/proxy/session behavior and representative functions. Test upgrade from the intended existing release with disposable data; do not treat synthetic CI fixtures as proof for every deployed schema.

Do not expose a real service or migrate real data until the target-host qualification and a separate deployment decision are complete. No SSH or other remote deployment credentials are required for publication; the current operator workflow is host-side pull.

### Production image security inventory

The separate image security job loads the same verified app and worker artifacts, installs Trivy 0.77.0 from its immutable release with a repository-pinned SHA-256 checksum, and scans the four local application images without rebuilding or pushing. It also resolves the pinned MariaDB and Redis references from the standalone production Compose file using disposable settings, pulls the exact linux/amd64 images and records their references. It records exact image IDs, scanner version, unfiltered vulnerability JSON and CycloneDX SBOMs in a 90-day artifact. The policy checks image identity, datastore repository digests, operating-system package inventory and nonempty SBOMs. Scanner or evidence errors fail CI. Findings of every severity are retained, including findings without a fix.

The Actions job summary shows whether all six production images meet the vulnerability threshold. On PRs and ordinary pushes, a successful security job means the scan and evidence checks completed. A **Blocked** verdict on that summary means the same findings would stop an enabled main publication. Any HIGH or CRITICAL finding in any of the six images blocks that publication, regardless of fix availability.

To check a candidate offline, download its `production-image-security-<attempt>` artifact from the exact CI run and run the policy from the corresponding source revision against the extracted directory:

```bash
python3 tests/shell/production-image-security-policy.py /path/to/extracted-image-security --enforce
```

Use the command's exit status to verify the threshold and refer to the unfiltered JSON to review findings. The inventory covers the four application images and both pinned datastore images. Use the policy from the exact candidate revision: older four-image artifacts do not meet the new six-image evidence requirements. The GHCR manifest still contains only the four application images; datastore references remain in the checksummed Compose file. The protected publishing job additionally attests each of the four verified GHCR OCI manifest digests, pushes the attestations to the registry and verifies them against the repository, workflow, main ref and exact source commit. The final release archive and its checksum sidecar are signed and verified before the release artifact is uploaded with its signature bundle. Actual registry-backed qualification remains pending the first authorized publication. A failed publishing run can leave pushed images or attestations behind; only a successful authorized run and verified bundle are release candidates.

### Signed production archive provenance qualification

Run the regular CI workflow manually on `develop`. After all prerequisite jobs succeed, the `Attest validated production archives` job downloads the exact app and worker artifacts, checks their checksums and loaded image IDs, and signs the two archives and their identity/checksum records using GitHub Artifact Attestations (SLSA build provenance, Sigstore). The signing job alone receives OIDC and attestation write permissions; it has no package write access. It verifies all six files against the signed bundle, repository, CI workflow, develop ref and exact source commit on a GitHub-hosted runner. Download `production-archive-provenance-<attempt>` and the corresponding app and worker artifacts from the same run and attempt. The archives expire after seven days; retain them together with the 90-day signature bundle if needed.

For independent verification, use a current GitHub CLI and the exact trusted source commit from the run:

```bash
gh attestation verify /path/to/production-app/images.tar.gz \
  --bundle /path/to/attestation.jsonl --repo lowtower/Runalyze \
  --signer-workflow lowtower/Runalyze/.github/workflows/ci.yml \
  --source-ref refs/heads/develop --source-digest "$EXPECTED_COMMIT" \
  --deny-self-hosted-runners
```

Repeat for both archives and their identity/checksum files. The archive digest is not a registry manifest digest. This manual qualification is not a release prerequisite yet, does not certify vulnerability absence, and never publishes to GHCR. A successful report-only security scan can still contain blocking findings. The signing step does not establish a complete reproducible-build dependency inventory or a particular SLSA build level.

### Qualifying datastore image updates

Run the manual **Datastore image qualification** workflow from the default branch and enter explicit official MariaDB and Redis candidate tags (prefer the currently supported version series). The workflow resolves the tags to immutable upstream digests, pulls linux/amd64, and scans both the current Compose pins and the candidate pair with the same Trivy database. It records the resolved references, image IDs, complete vulnerability reports and CycloneDX SBOMs in a separate `datastore-qualification-<attempt>` artifact. Compare the baseline and candidate reports, including newly introduced findings, not just totals. A successful workflow means evidence collection succeeded; neither a successful run nor a passing datastore-only threshold authorizes publication.

The workflow never modifies the repository, starts database services or publishes images. If candidates are suitable, update the production Compose and PHPUnit service pins together in a separately reviewed PR with `ci:images`, and validate the full Docker lifecycle. Existing installation upgrades still require a separately qualified datastore maintenance procedure. The full six-image release policy remains mandatory; datastore-only evidence cannot be used with `--enforce`.

## Single-file self-hosting

`docker/self-hosting/docker-compose.yaml` is the template for an installation from one file (#716). It is not usable on its own yet: a release has to replace the three image variables with digest references, and creating the first administrator is still missing (#611).

On `docker compose up -d` the one-shot services run in this order:

1. `secrets` generates the application secret and both database passwords once. It stops if secrets are missing while the database volume already contains data.
2. `volumes` prepares the data volumes, like `volume-init` in the operator setup.
3. `database-setup` installs the schema into an entirely empty database. An existing database is only checked. Pending migrations or an unknown state stop the start; nothing is updated automatically.

The passwords are files in the `secrets` volume. The entrypoint reads them through `APP_SECRET_FILE` and `DATABASE_PASSWORD_FILE`, so `docker compose exec` does not see them. Run console commands through the entrypoint instead:

```sh
docker compose exec --user www-data app runalyze-entrypoint.sh php bin/console about
```

Back up the `secrets` volume together with the database. The database is not accessible to the application without it.

The default address is `http://localhost:8080`. Production otherwise requires an HTTPS origin. Session cookies stay restricted to secure connections. Browsers that do not treat `localhost` as secure, such as Safari, need HTTPS to sign in.

CI starts this file with the built production images in `tests/shell/self-hosting-startup-test.sh`.

## Versioned release bundle

After all four GHCR digest references have been verified, the publishing job validates the manifest checksum, exact repository, commit, run and attempt, platform, schema, target set, unique JSON keys, image tags, digest reference format and image IDs. It generates `runalyze-release-<commit-prefix>-<run-id>-<attempt>.tar.gz` and an adjacent SHA-256 checksum. The artifact contains the standalone Compose file, manifest, generated release.env, secret-free operator configuration template, Compose wrapper, backup/restore/deployment helpers, operator README and internal checksums. No build override, source checkout or real credentials are included.

The wrapper checks internal checksums, explicitly selects the bundled Compose file, keeps release references separate from the operator configuration and rejects inherited/private image overrides. It supports Docker Compose. The QA job exercises the builder and extracted bundle with synthetic manifests and resolves the actual Compose configuration without pulling images or accessing GHCR. See the bundled README for installation prerequisites. This is not a signed attestation or a deployment orchestrator. Archive artifact retention is 90 days; retain authorized releases externally as needed.


### Cold system backup

The standalone release includes `backup.sh`, an offline system backup helper for all seven existing named volumes. It is separate from the user-level backup worker. See the bundled release README for the exclusive maintenance procedure, required clean shutdown, cooperative lock, read-only archive access, sensitive backup storage and physical restore compatibility. The production worker integration test exercises the helper with real disposable Docker volumes and a synthetic registry-reference lookup; actual GHCR access is not required for this test. Successful archive checks are not a restore test. No automated restore or deployment is enabled.


### Non-destructive system recovery

The release includes `restore.sh`, which validates a complete cold backup and the matching release and image identities before creating seven new named volumes for an explicitly confirmed recovery project. It rejects existing target volumes, checksum errors and unsafe archive members, preserves numeric ownership and does not start services or remove any volume. The existing disposable worker integration test restores the actual cold backup into a second project, checks database records, Redis state, user backup files and app startup/HTTP. See the bundled README for prerequisites and physical recovery limitations. No automatic rollback or target-host cutover is enabled.


### Controlled application upgrade

The candidate release contains `deploy.sh` for existing installations with unchanged Compose topology and database/Redis images. It validates both releases, pulls and verifies candidate application images, holds a shared maintenance lock through the mandatory cold backup and explicit migration, checks schema and health, and records the deployment journal. Failures after shutdown stop application writers without destructive rollback. See the bundled README for prerequisites and operator recovery. Deterministic QA fixtures exercise sequencing and failure gates; actual two-release fixture migration and recovery are validated on Docker.


### Upgrade integration fixture

The production worker smoke test exercises the actual deployment helper against its existing disposable Docker project after backup and restore checks. Test-only derived images reuse the validated application and worker images and add a successful Doctrine migration, then a deliberately failing migration that leaves a partial MariaDB schema change. Synthetic registry references resolve to local image tags; no GHCR access is required. The test verifies the successful migration and exact candidate image identities, preserved database and Redis state, unchanged datastore containers, fail-closed writer shutdown after the broken migration, and recovery of the pre-failure backup into a separate project. These fixture migrations do not model a historical production schema. Actual authorized registry releases remain a separate validation requirement.


### In-flight Messenger shutdown fixture

The production worker integration test derives a temporary worker image with a test-only message and handler. It uses a dedicated Doctrine queue and filesystem handshake to stop the actual Messenger consumer with SIGTERM while the first of two messages is being handled. The test requires signal handling while the handler remains blocked, completion and acknowledgement of the first message, exit status zero, and an untouched second message still pending. It removes the fixture queue/cache and resumes the normal backup worker before the existing cold backup/upgrade checks. No test-only handler is shipped in production images. This demonstrates Messenger lifecycle behavior under Docker; actual long-running Python subprocess handling is tested separately below.


### Production worker readiness

All specialized worker images inherit the same lightweight readiness healthcheck. Production Messenger events record a container-local marker, and the probe verifies PID 1 is the consumer with a registered SIGTERM handler. CI checks non-consumer rejection, healthy real workers, readiness while a fixture handler is blocked, resumed worker readiness, and fail-closed deployment when a writer is unhealthy. The probe does not assert continuous queue connectivity or bound the duration of a message handler. The shared development full image does not inherit the production worker healthcheck.


### Physical system backup and recovery

The shared `production-system-backup-test.sh` uses Docker Compose with a real registered test account, a completed user backup and a persistent Redis fixture. The test stops writers before datastores, invokes the actual release backup/restore scripts, verifies all seven physical archives and negative guards, compares original and recovered numeric volume root ownership/modes, starts a separate recovery project, verifies MariaDB account and Redis data, checks the restored user backup and HTTP login, and leaves the original stopped. Only synthetic GHCR reference inspection is translated to existing local image tags; archive creation, extraction, container and volume operations are real. No registry access or target-host deployment is involved. Upgrade orchestration is covered by the subsequent shared upgrade integration test. The subsequent Python subprocess shutdown test exercises the same production worker lifecycle before cold backup.


### Production upgrade and failed migration recovery

The shared `production-upgrade-integration-test.sh` uses Docker Compose. It derives test-only candidate images from the four verified prebuilt production images, introduces a successful and a deliberately failing Doctrine migration, and invokes the real release deployment and restore scripts. The source project is restarted after physical recovery testing. The test verifies the successful migration and exact candidate image identities, preserved account and Redis data, unchanged datastore containers, and fail-closed behavior after partially applied DDL. It recovers the last successful release in a separate disposable project and checks the recovered schema, Redis value and HTTP login. Synthetic registry references and pulls are resolved locally; no real registry publication or deployment is performed. Numeric image IDs are normalized to the manifest's canonical sha256 form. Production scripts and publication prerequisites are unchanged pending qualification.


### Immutable production datastore images

The production Compose file pins MariaDB and Redis by upstream tag plus digest; PHPUnit uses the same digests. The Docker production jobs pull these exact references from the standalone Compose configuration. The initial digests were taken from the successful #468 PHPUnit CI run, not from a new version selection. The checksummed release Compose file carries these two references, while the GHCR manifest contains the four application images. Development Compose keeps its existing version tags. Review upstream security updates and deliberately update both production Compose and PHPUnit references together; digest pinning does not replace vulnerability monitoring. A datastore digest change requires a separately reviewed infrastructure maintenance procedure: the existing deployment helper refuses a changed Compose file and never upgrades the datastores automatically.


### In-flight Python subprocess shutdown

The shared `production-messenger-shutdown-test.sh` runs on Docker Compose using a test-only image derived from the verified poster worker. The fixture handler invokes the packaged virtual environment's Python interpreter through Symfony Process, records its PID and waits for an explicit release marker. SIGTERM is delivered to the Messenger consumer while the child is active. The test requires the consumer to acknowledge the signal while the child remains alive, lets the child finish, checks both child and handler completion markers and exit status zero, and confirms that the current message is acknowledged while the next remains pending and undelivered. No message reaches the failed queue. It removes only the fixture messages/cache/markers and waits for the regular poster worker's actual readiness before cold backup. This is a deterministic subprocess lifecycle test, not a real GPS rendering, Garmin API integration or a guarantee that arbitrarily long jobs finish within deployment stop timeouts.


### Production GPS poster rendering

The shared `production-poster-test.sh` persists a deterministic synthetic running route with 101 coordinates and a 2 km training through the production Doctrine entities for the existing disposable smoke account. It dispatches a normal grid poster message through Messenger and uses the original poster worker image, without a test handler or external map service. The Docker tests run the test before the shutdown and physical backup checks. Success requires an empty message table, an account-specific success notification, exactly one readable PNG with the expected filename, PNG signature and 4000-pixel height in the shared application data volume, cleaned temporary JSON/SVG files and a ready poster worker. The existing Docker no-data case remains unchanged. This tests the rendering pipeline, not GPS import, all poster layouts or external map services.


### Historical password schema migration

The production historical migration test imports the unchanged installer schema from commit `9991d2deea3b39050c8e82f0f7a192f5a9387845` (Git blob `5a740d5fd59126b97b758e8bc6385a09358c0543`) into a separate disposable project on Docker. Its synthetic migration history represents the 65 versions through Version20260924120000. A synthetic legacy account, sport and training are inserted. The actual startup gate must refuse the pending migrations; the production maintenance helper then executes Version20261101120000 and Version20261222120000 and verifies the password column. The test compares account/sport/training data before and after, checks the password column width and unchanged SHA-256 hash, exercises Symfony's migration-aware hasher and the real account repository's password upgrade, verifies the persisted modern hash and starts the actual production services. This is a historical installer-schema fixture, not an old running application or a production database dump. It does not exercise browser-triggered password rehash or historical-release backup/restore orchestration; the separate deployment tests cover backup and recovery with synthetic migrations.
