# Develop RUNALYZE locally

Install Git, Docker Engine and Docker Compose v2. The development stack mounts your checkout and uses one image for the app and the worker. Keep the default loopback bindings.

## Clone and start

```sh
git clone --branch develop https://github.com/lowtower/Runalyze.git
cd Runalyze
docker compose config --quiet
docker compose build app
docker compose up -d --no-build
docker compose ps -a
docker compose logs --tail=100 app
```

Stop on failure. Wait for `RUNALYZE started` in the app log. The app reads the startup script from the checkout and synchronizes the shared Composer vendor volume against the checked-out lockfile at startup. PHP dependency changes alone do not require a rebuild. Rebuild after changes to PHP, system libraries, image configuration or other build-time tools.

## Initialize the database

### New database

Run these commands once on an empty database. The worker waits for the app to start and restarts until the database is initialized. The database must be initialized explicitly before opening the application in the browser.

```sh
docker compose exec --user www-data app php bin/console runalyze:install --dry-run --skip=admin
docker compose exec --user www-data app php bin/console runalyze:install --skip=admin
```

The command prepares the database and Messenger without creating an administrator. Do not run it on an existing database; use the update instructions below. Open [RUNALYZE](http://localhost:8080), register and follow the activation link in [Mailpit](http://localhost:8025).

### Existing development database

For a v4.3 database, follow [Upgrade from v4.3](Upgrade-from-v4.3.md).

Back up the development database and verify that you can restore it. Check the migration status and list the versions without running any migrations.

```sh
docker compose exec app php bin/console runalyze:update --dry-run
```

> [!WARNING]
> Some [data migrations from 2016 and 2017](Database.md#migrations) write directly to the database even with `doctrine:migrations:migrate --dry-run`. To test an upgrade, run it on an isolated copy restored from the backup.

Review the pending versions in the [changelog](../../CHANGELOG.md). The application update runs migrations first and sets up Messenger transports only if migrations succeed. When you are ready to apply them to the development database, run the following command.

```sh
docker compose exec app php bin/console runalyze:update
```

## Configure and test

Check the [installation status](../lamp-installation.md#check-the-installation) as the user that runs the application.

```sh
docker compose exec --user www-data app php bin/console runalyze:system:status
```

Use `.env.local` for [optional application settings](Configuration.md). For Compose overrides such as `APP_PORT=8088`, create `.env.compose.local` and use `docker compose --env-file .env.compose.local` consistently from the first start. Changing credentials after MariaDB initializes requires updating database accounts separately.

```sh
docker compose exec app php bin/console about
docker compose exec app composer test:setup
docker compose exec app composer test:parallel
docker compose stop
```

`composer test:setup` recreates the test databases. They are separate from the development database. See [test infrastructure](../phpunit-test-infrastructure.md) for single tests and other commands.

Resume with `docker compose up -d --no-build`. After changing branches with different PHP dependencies while the containers are running, recreate the app and worker without deleting any data volumes:

```sh
docker compose up -d --no-build --force-recreate app worker
```

See [Docker configuration](../../deploy/docker/README.md) for the services, ports and browser tests, [frontend builds](../frontend-build.md) for asset changes and [translations](../translations.md) for new texts of the interface. Create feature branches from `develop` and target it in pull requests.

See [Troubleshooting](Troubleshooting.md) for common installation and runtime errors.
