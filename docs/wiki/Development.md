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

Stop on failure. Wait for `RUNALYZE started` in the app log. Rebuild after changes to image inputs.

## Initialize the database

Only for a **new, empty** application database, run once:

```sh
docker compose exec app php bin/console runalyze:install:database
docker compose exec app php bin/console messenger:setup-transports
```

For an existing development database, **create a backup first**, then review pending migrations instead:

```sh
docker compose exec app php bin/console doctrine:migrations:status
docker compose exec app php bin/console doctrine:migrations:migrate --dry-run
```

After reviewing, repeat the migration command without `--dry-run`. The worker restarts until the database is initialized. Open [RUNALYZE](http://localhost:8080), register and follow the activation link in [Mailpit](http://localhost:8025).

## Configure and test

Use `.env.local` for [optional application settings](Configuration.md). For Compose overrides such as `APP_PORT=8088`, create `.env.compose.local` and use `docker compose --env-file .env.compose.local` consistently from the first start. Changing credentials after MariaDB initializes requires updating database accounts separately.

```sh
docker compose exec app php bin/console about
docker compose exec app composer test:setup
docker compose exec app composer test:parallel
docker compose stop
```

`composer test:setup` recreates the test databases. They are separate from the development database. See [test infrastructure](../phpunit-test-infrastructure.md) for single tests and other commands.

Resume with `docker compose up -d --no-build`. See [Docker configuration](../../deploy/docker/README.md) for the services, ports and browser tests, [frontend builds](../frontend-build.md) for asset changes and [translations](../translations.md) for new texts of the interface. Create feature branches from `develop` and target it in pull requests.
