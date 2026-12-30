# RUNALYZE (lowtower fork)

[![Development CI](https://github.com/lowtower/Runalyze/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/lowtower/Runalyze/actions/workflows/ci.yml)
[![Stable CI](https://github.com/lowtower/Runalyze/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/lowtower/Runalyze/actions/workflows/ci.yml)
[![CodeQL](https://github.com/lowtower/Runalyze/actions/workflows/codeql.yml/badge.svg?branch=develop)](https://github.com/lowtower/Runalyze/actions/workflows/codeql.yml)
[![PHP](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)](composer.json)
[![Symfony](https://img.shields.io/badge/Symfony-8.2-000000?logo=symfony&logoColor=white)](composer.json)
[![Production](https://img.shields.io/badge/production-LAMP-D22128?logo=apache&logoColor=white)](docs/lamp-installation.md)
[![License](https://img.shields.io/badge/license-see%20scope-lightgrey)](LICENSING.md)

RUNALYZE is a training analysis platform for athletes. This fork is based on
[Runalyze v4.3.0](https://github.com/Runalyze/Runalyze/releases/tag/v4.3.0) and is being modernized step by step to **PHP 8.5** and **Symfony 8.2**
while staying a self-hosted application.

It continues the fork [codeproducer198/Runalyze](https://github.com/codeproducer198/Runalyze)
by Hawk (codeproducer198), who developed most of the additions listed under
[Highlights](#highlights-of-this-fork) between July 2020 and June 2026.

- Original project: [Runalyze/Runalyze](https://github.com/Runalyze/Runalyze)
- Preceding fork: [codeproducer198/Runalyze](https://github.com/codeproducer198/Runalyze)

## Get started

**5.0 is in development.** Keep v4.3 in production until a [stable release](docs/lamp-installation.md#choose-a-release) is available. Use Docker Compose to test the current development branch.

- **Self-hosting** — Use the [automated installer](docs/lamp-installation.md#automated-installation) on a fresh, dedicated Ubuntu 26.04 server (amd64) or follow the [manual and browser setup guide](https://github.com/lowtower/Runalyze/wiki/Installation).
- **Diagnostics** — Check an existing installation with [`runalyze:system:status`](docs/lamp-installation.md#check-the-installation) and follow [Troubleshooting](https://github.com/lowtower/Runalyze/wiki/Troubleshooting).
- **Development** — [Clone the repository and start the local stack](https://github.com/lowtower/Runalyze/wiki/Development) with Docker Compose.
- **Optional integrations** — [API keys, map credentials and proxies](https://github.com/lowtower/Runalyze/wiki/Configuration). No provider key is needed for basic installation.
- **Maintenance** — [Update](https://github.com/lowtower/Runalyze/wiki/Updating), [upgrade from v4.3](https://github.com/lowtower/Runalyze/wiki/Upgrade-from-v4.3) or [back up and restore](https://github.com/lowtower/Runalyze/wiki/Backup-and-Restore).

> [!CAUTION]
> **Create a full backup before every update, and check that you can restore it.**
> Database migrations cannot be undone reliably: MariaDB does not roll back schema changes, and some migrations are irreversible. After a failed or completed migration, only the backup brings the previous state back.
>
> See [Back up and restore](https://github.com/lowtower/Runalyze/wiki/Backup-and-Restore).

## Highlights of this fork

- Extended Garmin FIT import: training effects (aerobic/anaerobic/benefit),
  respiration rate, self-evaluation, performance condition, PacePro plans and
  custom targets, workout auto-mapping to training types, heart-rate zones
- Additional sports and activities: hiking, mountain climbing, bouldering,
  E-MTB, HIIT, strength training, and extended swimming evaluation
  (rest laps, SWOLF, 100 m intervals)
- Route enrichment via OpenStreetMap/Overpass and historical weather data
  via [MeteostatNet](https://meteostat.net)
- REST endpoint `POST /api/import/activity` for bulk activity upload, with
  revocable API tokens
- Export of all activities as TCX or GPX files in one ZIP archive
- Optional [two-factor authentication](https://github.com/lowtower/Runalyze/wiki/Two-Factor-Authentication)
- Administration area for accounts, failed background jobs and the state of the
  system
- Auto detection of training types (interval, regeneration, tempo, basic
  endurance) from Garmin self-evaluation data

See the [CHANGELOG](CHANGELOG.md) for the complete, dated history and the
required database migrations.

## Documentation

- [LAMP installation](docs/lamp-installation.md)
- [Development setup with Docker and branch/release workflow](deploy/docker/README.md)
- [docs/](docs/) — administration interface, frontend build, plugin
  architecture, tests, translations and modernization notes
- [Wiki](https://github.com/lowtower/Runalyze/wiki/Home) — user guide,
  configuration reference, device notes and database snippets
- [Licensing](LICENSING.md) — AGPL-3.0-only for independent work by lowtower,
  [upstream licensing history](docs/licensing/upstream-952.md) and the
  [component inventory](docs/licensing/components.md)

## Development

See the [contribution guide](CONTRIBUTING.md) for testing, licensing and pull requests.

- Branch model: `develop` (integration) → `main` (stable release). Feature and
  fix branches start from `develop`, pull requests target `develop`; see the
  [branch and release workflow](deploy/docker/README.md#branch-and-release-workflow)
- QA: PHPUnit, Rector, EasyCodingStandard (PSR-12), TwigCS and PHPStan level 8.
  `composer qa` runs all of them except PHPUnit
- [Tests](docs/phpunit-test-infrastructure.md): `composer test:setup` prepares
  the databases, `composer test:parallel` runs the whole suite
- CI: PHPUnit with a coverage gate against the base revision, static analysis,
  CodeQL, dependency audits, a LAMP installation, and browser tests in the
  development setup

## Status and support

This is a single-maintainer fork, run for personal use. It is provided as-is,
without warranty or responsibility for third-party installations — use it at
your own risk. Version 5.0.0 is in development and has not been released yet.

The interface is available in eight languages. English and German are maintained;
the other languages show English texts where a translation is missing,
especially for the additions of this fork.
