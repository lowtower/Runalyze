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

- **Self-hosting** — [Install RUNALYZE on a LAMP server](docs/wiki/Installation.md) with Apache, PHP-FPM and MariaDB.
- **Development** — [Clone the repository and start the local stack](docs/wiki/Development.md) with Docker Compose.
- **Optional integrations** — [API keys, map credentials and proxies](docs/wiki/Configuration.md). No provider key is needed for basic installation.
- **Maintenance** — [Update](docs/wiki/Updating.md), [upgrade from v4.3](docs/wiki/Upgrade-from-v4.3.md) or [back up and restore](docs/wiki/Backup-and-Restore.md).

> [!CAUTION]
> **Create a full backup before every update, and check that you can restore it.**
> Database migrations cannot be undone reliably: MariaDB does not roll back schema changes, and some migrations are irreversible. After a failed or completed migration, only the backup brings the previous state back.
>
> See [Back up and restore](docs/wiki/Backup-and-Restore.md).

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
- Optional [two-factor authentication](docs/wiki/Two-Factor-Authentication.md)
- Auto detection of training types (interval, regeneration, tempo, basic
  endurance) from Garmin self-evaluation data

See the [CHANGELOG](CHANGELOG.md) for the complete, dated history and the
required database migrations.

## Documentation

- [LAMP installation](docs/lamp-installation.md)
- [Development setup with Docker and branch/release workflow](docker/README.md)
- [docs/](docs/) — administration interface, frontend build, plugin
  architecture, security inventory and modernization notes
- [Wiki](docs/wiki/Home.md) — user guide,
  configuration reference, device notes and database snippets
- [Licensing](LICENSING.md) — AGPL-3.0-only for independent work by lowtower,
  [upstream licensing history](docs/licensing/upstream-952.md) and third-party terms

## Development

- Branch model: `develop` (integration) → `main` (stable release). Feature and
  fix branches start from `develop`, pull requests target `develop`; see the
  [branch and release workflow](docker/README.md#branch-and-release-workflow)
- QA: PHPUnit with xdebug coverage, Rector, EasyCodingStandard (PSR-12),
  PHPStan level 8
- Tests are grouped (`default`, `dependsOn`, `dependsOnOldDatabase`, `import`,
  `plugin`, `requiresDoctrine`, `requiresSqlite`, `requiresKernel`,
  `requiresClient`)
- CI: PHPUnit job against the exact base revision with a coverage gate,
  CodeQL, static analysis, dependency audits, a LAMP installation and
  a start of the development setup

## Status and support

This is a single-maintainer fork, run for personal use. It is provided as-is,
without warranty or responsibility for third-party installations — use it at
your own risk. New features are currently German-language only (translations
are not yet available).
