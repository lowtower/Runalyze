# RUNALYZE (lowtower fork)

[![Development CI](https://github.com/lowtower/Runalyze/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/lowtower/Runalyze/actions/workflows/ci.yml)
[![Stable CI](https://github.com/lowtower/Runalyze/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/lowtower/Runalyze/actions/workflows/ci.yml)
[![CodeQL](https://github.com/lowtower/Runalyze/actions/workflows/codeql.yml/badge.svg?branch=develop)](https://github.com/lowtower/Runalyze/actions/workflows/codeql.yml)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A5%208.5.12-777BB4?logo=php&logoColor=white)](composer.json)
[![Symfony](https://img.shields.io/badge/Symfony-8.1-000000?logo=symfony&logoColor=white)](composer.json)
[![Deployment](https://img.shields.io/badge/deployment-Docker%20%2F%20Podman-2496ED?logo=docker&logoColor=white)](docker/README.md)
[![License](https://img.shields.io/badge/license-see%20LICENSE.md-lightgrey)](LICENSE.md)

RUNALYZE is a free training analysis platform for athletes. This fork is based on
[Runalyze v4.3.0](https://github.com/Runalyze/Runalyze/releases/tag/v4.3.0), ships all
dependencies, and is being modernized step by step to **PHP 8.5** and **Symfony 8.1**
while staying a self-hosted, Docker-based instance.

- Original project: [Runalyze/Runalyze](https://github.com/Runalyze/Runalyze)
- This fork: all dependencies bundled, containerized, ready to run with
  [Docker](https://github.com/2er0/runalyze-docker)

## Highlights of this fork

- Extended Garmin FIT import: training effects (aerobic/anaerobic/benefit),
  respiration rate, self-evaluation, performance condition, PacePro plans and
  custom targets, workout auto-mapping to training types, heart-rate zones
- Additional sports and activities: hiking, mountain climbing, bouldering,
  E-MTB, HIIT, strength training, and extended swimming evaluation
  (rest laps, SWOLF, 100 m intervals)
- Route enrichment via OpenStreetMap/Overpass and historical weather data
  via [MeteostatNet](https://meteostat.net)
- REST endpoint `POST /api/import/activity` for bulk activity upload
- Auto detection of training types (interval, regeneration, tempo, basic
  endurance) from Garmin self-evaluation data

See the [CHANGELOG](CHANGELOG.md) for the complete, dated history and the
required database migrations.

## Requirements

- Docker or Podman with Compose (the only supported deployment)
- Development additionally: PHP >= 8.5.12, Composer, Node/Vite

## Quick start

```sh
docker compose build app
docker compose up -d --no-build
```

Use `--profile garmin` before `up` to include the optional Garmin worker.
Configuration, profiles, published ports and the production setup are documented
in the [Docker documentation](docker/README.md).

## Database migrations

```sh
bin/console doctrine:migrations:status --env=prod --show-versions
bin/console doctrine:migrations:migrate --env=prod [--dry-run]
bin/console doctrine:migrations:migrate --env=prod <version>
```

Run migrations as your project user. Changelog entries that require a migration
name the version explicitly.

## Documentation

- [Docker environment and branch/release workflow](docker/README.md)
- [docs/](docs/) — administration interface, frontend build, plugin
  architecture, security inventory and modernization notes
- [Wiki](https://github.com/lowtower/Runalyze/wiki) — user guide,
  configuration reference, device notes and database snippets
- [LICENSE.md](LICENSE.md) — current licensing status of this fork

## Development

- Branch model: `develop` (integration) → `main` (stable release). Feature and
  fix branches start from `develop`, pull requests target `develop`; see the
  [branch and release workflow](docker/README.md#branch-and-release-workflow)
- QA: PHPUnit with xdebug coverage, Rector, EasyCodingStandard (PSR-12),
  PHPStan level 5
- Tests are grouped (`default`, `dependsOn`, `dependsOnOldDatabase`, `import`,
  `plugin`, `requiresDoctrine`, `requiresSqlite`, `requiresKernel`,
  `requiresClient`)
- CI: PHPUnit job against the exact base revision with a coverage gate,
  CodeQL, static analysis, dependency audits and production image smoke tests

## Status and support

This is a single-maintainer fork, run for personal use. It is provided as-is,
without warranty or responsibility for third-party installations — use it at
your own risk. New features are currently German-language only (translations
are not yet available).
