# Develop RUNALYZE locally

Install Git, Docker Engine and Docker Compose v2. The development stack mounts your checkout and shares one image between the app and workers. Keep the default loopback bindings.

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

Stop on failure. Wait for `RUNALYZE started` in the app log. Rebuild after changes to image inputs. Add `--profile garmin` before `up` only if you need the optional worker.

## Initialize the database

Check the development database in [phpMyAdmin](http://localhost:8081). Only for a **new, empty** application database, run once:

```sh
docker compose exec app php bin/console runalyze:install:database
```

For an existing development database, **create a backup first**, then review pending migrations instead:

```sh
docker compose exec app php bin/console doctrine:migrations:status
docker compose exec app php bin/console doctrine:migrations:migrate --dry-run
```

After reviewing, repeat the migration command without `--dry-run`. Open [RUNALYZE](http://localhost:8080), register and follow the activation link in [MailHog](http://localhost:8025).

## Configure and test

Use `.env.local` for [optional application settings](Configuration.md). For Compose overrides such as `APP_PORT=8088`, create `.env.compose.local` and use `docker compose --env-file .env.compose.local` consistently from the first start. Changing credentials after MariaDB initializes requires updating database accounts separately.

```sh
docker compose exec app php bin/console about
docker compose exec app php vendor/bin/phpunit -c phpunit.xml.dist --filter TestBootstrapTest
docker compose stop
```

Resume with `docker compose up -d --no-build`. See [Docker configuration](../../docker/README.md) for ports and test infrastructure and [frontend builds](../frontend-build.md) for asset changes. Create feature branches from `develop` and target it in pull requests.
