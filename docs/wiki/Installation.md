# Installation

This fork is deployed with Docker or Podman and Compose. This is the only
supported deployment method.

## Requirements

- Docker or Podman with Compose
- Sufficient disk space for the database (activities, GPS routes) and backups

## Quick start (development stack)

```sh
docker compose build app
docker compose up -d --no-build
```

- Use `--profile garmin` before `up` to include the optional Garmin worker.
- The image must exist locally before starting individual workers.

## Local configuration

Compose reads the shell environment and the project root `.env`. Use an
optional, untracked `.env.compose.local` for infrastructure overrides:

```dotenv
APP_PORT=8080
DB_PORT=3307
DATABASE_NAME=runalyze
DATABASE_USER=runalyze
DATABASE_PASSWORD=replace-with-local-password
DB_ROOT_PASSWORD=replace-with-local-root-password
```

Recreate the stack with the overrides:

```sh
docker compose --env-file .env.compose.local up -d
```

Notes:

- `DATABASE_HOST=db` and `DATABASE_PORT=3306` are fixed inside the compose
  network; `DB_PORT` is only the published host port.
- Changing MariaDB initialization variables does not change existing database
  accounts in an initialized volume; update those accounts separately.
- Migrate old overrides `DB_NAME`, `DB_USER`, `DB_PASSWORD` to the
  `DATABASE_*` variables.
- Published ports bind to IPv4 loopback by default (`APP_BIND_ADDRESS`,
  `DB_BIND_ADDRESS`, `PMA_BIND_ADDRESS`, `MAILHOG_SMTP_BIND_ADDRESS`).

## Published development ports

| Service | Bind address variable | Default host port |
| --- | --- | --- |
| App | `APP_BIND_ADDRESS` | 8080 |
| MariaDB | `DB_BIND_ADDRESS` | 3307 |
| phpMyAdmin | `PMA_BIND_ADDRESS` | 8081 |
| MailHog SMTP | `MAILHOG_SMTP_BIND_ADDRESS` | 1025 |

## Production deployment

The production targets are described in the
[repository Docker documentation](https://github.com/lowtower/Runalyze/blob/develop/docker/README.md)
and the `docker-compose.prod*.yaml` files. The release pipeline is still being
set up (see repository issue #448).

## First steps

1. Open the app URL and create your account.
2. Configure your sports and equipment (see [Configuration](Configuration)).
3. Import your first activities, e.g. via FIT upload or the REST endpoint
   (see [Features](Features)).

See also: [Database](Database) for migrations.
