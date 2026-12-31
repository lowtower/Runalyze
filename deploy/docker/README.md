# Development with Docker Compose

Docker is only for development and tests. For production, install RUNALYZE on a [LAMP server](../../docs/lamp-installation.md).

## Services

`docker-compose.yml` mounts the checkout into the containers. Build the image before the first start and after changing the Dockerfile or build-time dependencies (for example the PHP runtime, system libraries or poster tools):

```sh
docker compose build app
docker compose up -d
```

| Service | Purpose | Started by default |
| --- | --- | --- |
| `app` | Web server, Composer and tests | yes |
| `worker` | Backups and posters, with the image of `app` | yes |
| `db` | Development database | yes |
| `db-test` | Test databases, kept in memory | yes |
| `mailpit` | Shows outgoing mail at `http://localhost:8025` | yes |
| `phpmyadmin` | Database administration at `http://localhost:8081` | `docker compose --profile tools up -d` |
| `frontend` | Builds the committed assets | `docker compose run --rm frontend` |

Put personal additions into `docker-compose.override.yaml`. Compose loads it automatically and Git ignores it.

After updating a checkout from the setup with separate workers, Redis and MailHog, remove the old containers with `docker compose up -d --remove-orphans`. A `MAILER_DSN` or `MAILHOG_*` setting of your own has to name `mailpit` and `MAILPIT_*` instead. The volume `redis-data` is no longer used.

### Moving the database from MariaDB 12.3 to 11.8

The development setup uses MariaDB 11.8, like the LAMP installation. It cannot read the files of version 12.3, so it starts with an empty volume. To keep your development data, write a dump while the old containers still run, before `docker compose up`:

```sh
docker compose exec -T db sh -c 'exec mariadb-dump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction "$MYSQL_DATABASE"' > runalyze-12.3.sql
docker compose up -d --remove-orphans
docker compose exec -T db sh -c 'exec mariadb -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < runalyze-12.3.sql
```

The old volume `database_data` stays until you remove it.

## Branch and release workflow

`develop` is the integration branch and intended repository default. `main` is the stable release branch. Start feature and fix branches from `develop` and open pull requests against it. Promote a tested development revision through a release pull request from `develop` to `main`. For an urgent production fix, branch from `main`, merge through a pull request into `main`, then merge the resulting `main` back into `develop` through a pull request. Preserve shared branch history; do not force-push either permanent branch. Prefer merge commits for promotion and back-merges so the common history is retained.

CI runs on pushes to both permanent branches and on pull requests, including stacked ones. PHPUnit runs in the `app-runtime` target of the Dockerfile, which contains PHP, the system libraries and Composer but no sources or dependencies. The same image measures the coverage of the pull request and of its exact base revision. The coverage of a base revision comes from a cache only if the runtime fingerprint matches and the PHPUnit configuration is unchanged. Two more jobs start the development setup and install RUNALYZE on a LAMP server.

Repository administrators should set `develop` as the default branch and enable rulesets for `main` and `develop` requiring pull requests, resolved conversations, successful required CI checks, and blocking force pushes and deletion. For a single maintainer, do not require an independent reviewer unless one is available. Configure the required checks only after the workflow has run successfully on the new targets. The conditional coverage-comment job is informational; the actual coverage gate runs in PHPUnit. Dependabot version updates follow the default branch; keep security updates enabled and review their target branches separately.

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

The app, the worker, MariaDB and phpMyAdmin use the same interpolated database credentials. `DATABASE_HOST=db` and `DATABASE_PORT=3306` are fixed inside the development network. `DB_PORT` is only the published host port. Changing MariaDB initialization variables does not change existing database accounts in an initialized volume; update those accounts separately before changing credentials.

Migrate old Compose overrides `DB_NAME`, `DB_USER` and `DB_PASSWORD` to `DATABASE_NAME`, `DATABASE_USER` and `DATABASE_PASSWORD`. Do not put Compose database credential overrides solely in Symfony's local Dotenv files. Doctrine reads the individual `DATABASE_*` settings directly; a database connection URL is not used.

## Published development ports

Published ports bind to IPv4 loopback by default. This prevents accidental exposure of development services to the local network while preserving access from the host.

| Service | Bind address variable | Default host port |
| --- | --- | --- |
| App | `APP_BIND_ADDRESS` | 8080 |
| MariaDB | `DB_BIND_ADDRESS` | 3307 |
| phpMyAdmin | `PMA_BIND_ADDRESS` | 8081 |
| Mailpit SMTP | `MAILPIT_SMTP_BIND_ADDRESS` | 1025 |
| Mailpit UI | `MAILPIT_UI_BIND_ADDRESS` | 8025 |

All five bind address variables default to `127.0.0.1`. To allow access to the app from another device, set `APP_BIND_ADDRESS` to an appropriate host interface IPv4 address in `.env.compose.local` and recreate the containers. Setting it to `0.0.0.0` exposes the app on all IPv4 interfaces; only do so intentionally on a trusted network. Keep the database and development tools on loopback unless remote access is specifically needed. These settings do not affect inter-container networking.

## PHP configuration

`deploy/docker/php/runalyze.ini` holds the settings. PHP shows errors and OPcache checks the timestamps, so source edits are visible at once. Rebuild the image after changing the file. The settings for a LAMP server are in `deploy/lamp/runalyze.ini`.

The image sets `APP_ENV=dev`. Use `test` and `test_empty` for single console and PHPUnit commands in the running container.

## Browser tests

The browser tests in `tests/browser` use the running application with Google Chrome. They import an activity and create a backup, so use an account for tests:

```sh
npm ci
RUNALYZE_USERNAME=name RUNALYZE_PASSWORD=password npx playwright test
```

## Runtime directory permissions

The development application entrypoint grants shared write permissions to `data/` and `var/` only. It no longer recursively changes ownership, modes or ACLs of the entire web root. The remaining `data/` and `var/` permissions are intentionally retained for compatibility with the legacy file cache, downloads, imports, backups and Symfony runtime files.

Existing checkouts may retain ownership or ACLs from previous versions of the entrypoint. This change does not automatically revoke those permissions or overwrite developer-specific permissions.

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

See the [frontend build documentation](../../docs/frontend-build.md) for rebuilding committed Vite assets and restoring tracked vendor files.

## Startup

The app container installs missing Composer dependencies, clears `data/cache/` and `var/cache/`, and downloads the timezone database, the place index and the list of disposable email domains. Startup continues with a warning if a download fails. The worker waits until the app container has finished. Run the downloads again with:

```sh
docker compose exec app composer download:timezone-database
docker compose exec app composer download:place-database
docker compose exec app composer download:disposable-domains-list
```

Each download is checked before it replaces the existing file. The disposable-domain list is refreshed from the latest upstream commit. The installer verifies the Git blob and the retained license notice before using the data, and records the exact source revision and SHA-256 in `data/email/disposable-domains.source.json`. An unchanged list is reused; a failed refresh leaves the previous list in place. The first startup downloads a pinned 50 MiB archive and builds the [timezone index](../../tools/timezone/README.md) locally. Later starts reuse a valid current index. The old database is incompatible. Rebuild the app image after upgrading.

## Restart behavior

The app and worker run the entrypoint from the mounted checkout. The app synchronizes the named Composer vendor volume with the checked-out lockfile before starting; the worker waits for the app to be healthy. Recreate both containers with `docker compose up -d --no-build --force-recreate app worker` after switching branches while they are running. No vendor or database volume deletion is required.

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

The committed `.env` contains development defaults. `.env.dist` is the template for an [installation on a LAMP server](../../docs/lamp-installation.md). Supply a unique application secret and database password for production; do not copy development credentials.

Symfony reads Dotenv files directly from the mounted checkout. Compose no longer injects the entire `.env.local` as real environment variables. A local file is not required for startup.

Symfony's usual precedence is `.env`, `.env.local`, `.env.<environment>`, then `.env.<environment>.local`, with real environment variables taking precedence. The standard test environment skips `.env.local`. For development-specific overrides, prefer `.env.dev.local`, especially for `APP_SECRET` and `APP_DEBUG` because `.env.dev` defines those defaults.

For example, in `.env.dev.local`:

```dotenv
MAILER_DSN=smtp://mailpit:1025
MAIL_LOCALDOMAIN=http://localhost:8080
```

For authenticated SMTP, use a DSN such as `smtps://username:password@smtp.example.com:465` with URL-encoded credentials. Do not commit credentials.

Variables explicitly injected by Compose (including database credentials, test database connection settings, APP_ENV and container roles) cannot be overridden through Symfony Dotenv. Configure infrastructure variables through Compose instead. Settings consumed directly by shell scripts must also be provided explicitly to those scripts or containers; Symfony Dotenv is not a shell environment file.

The test setup script defaults to the dedicated `db-test` service, never to `db`. It recreates the two configured test databases. For tests outside Compose, explicitly set `DB_TEST_HOST` and `DB_TEST_PORT` in the shell, along with any custom test database names and credentials. Use the same values for setup and PHPUnit. Never point test setup at a production database server. Both test environments disable mail and live Overpass requests by default. PHPUnit also sets its own application environment and mail transport. The local Compose and Symfony files are excluded from Git and the image build context.

### Request limits

The counters are files below `var/share` and need no Redis. An installation therefore runs on one web server, which also keeps the session files. Password changes require the same session that rendered the current recovery link's form.

The existing sliding windows have the following defaults. Set positive integers in the PHP process environment to tune the counts. On a LAMP server, set them in `.env.local`.

| Variable | Default | Window | Key |
| --- | ---: | --- | --- |
| `REGISTRATION_IP_LIMIT` | 10 | 15 minutes | Client network |
| `PASSWORD_RECOVERY_IP_LIMIT` | 10 | 15 minutes | Client network |
| `PASSWORD_RECOVERY_ACCOUNT_LIMIT` | 3 | 1 hour | Account |
| `BACKUP_GENERATION_ACCOUNT_LIMIT` | 3 | 1 hour | Account |
| `POSTER_GENERATION_ACCOUNT_LIMIT` | 10 | 15 minutes | Account |

Registration and recovery count POSTs across all locales. Symfony resolves the client address using the [trusted proxy configuration](../../docs/lamp-installation.md#reverse-proxy). Each IPv4 address and each IPv6 /64 has a separate quota. Exceeding the recovery account quota still returns the generic confirmation without sending another email. Other exhausted quotas return HTTP 429 with `Retry-After`. Backup and poster quotas apply only to eligible submissions.

Symfony Lock serializes the updates of each counter with lock files in `var`. Clearing the limiter pools resets the quotas. The switch from Redis to files starts fresh windows. Keep independent rate limiting at the reverse proxy for traffic spikes.

## Dependency security audits

CI audits the Composer lockfile twice, with and without development dependencies, and the npm lockfile including build dependencies. The audits run no package scripts. Known Composer advisories and npm advisories of any severity fail the job. Abandoned packages are only reported. The JSON results are in the `dependency-audit-lockfiles` artifact.

The custom `runalyze/*` packages are pinned to full commit SHAs, and public advisory databases do not reliably cover them. To update one, review the target commit, change the source reference in `composer.json` and regenerate its lockfile entry with Composer.
