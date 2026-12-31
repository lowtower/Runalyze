# Contributing to RUNALYZE

Start a branch from `develop` and open your pull request against `develop`.
Use English for code, documentation, issues and pull requests. Keep each
change focused so reviewers can reproduce the problem and verify the fix.

## Before you start

- Search existing issues, services in `src/` and tests for related work.
  Discuss changes to stored data or supported workflows before implementing them.
- Follow the [development guide](docs/wiki/Development.md) to start Docker
  Compose and initialize a local database. Use synthetic data for tests.
  Remove GPS tracks, account details and secrets from public reports.
- Read [Licensing this fork](LICENSING.md) and identify the origin of any
  code, data or assets you plan to use.

## Licensing new contributions

For **new, independent software** you contribute, license your work under
[AGPL-3.0-only](LICENSES/AGPL-3.0-only.txt). Confirm this in the pull request
only if you hold the necessary rights, the software can be identified and
used separately from the application, and it contains no code copied or
adapted from others. Record the copyright holder and
`SPDX-License-Identifier: AGPL-3.0-only` in each qualifying new file using
its comment syntax. If the format has no comments, record the notice in an
adjacent file and identify the covered files.

For **changes to existing code**, preserve notices and identify any upstream
source or adaptation in the pull request. A Symfony port of legacy code
remains an adaptation even in a new file. Do not apply a blanket AGPL header
to mixed or inherited code. If origin or permission is unclear, describe the
gap and ask the maintainer before including the material.

For **third-party dependencies, assets and data**, record the source, exact
version or revision, license evidence and required notices in the
[component inventory](docs/licensing/components.md) or the reports it links
to. Update lockfiles and check the credits on the About page. Remove stale
credits when removing a component after checking for other uses.

## Implement and test

- Prefer existing Symfony components and inject services through constructors.
  Use native PHP types, PSR-12 and four spaces for indentation.
- For a bug, reproduce it with a failing test first. Extend an existing test
  where practical. Cover error paths and use the relevant PHPUnit groups.
- Update user guides in [docs/wiki](docs/wiki/) alongside behavior changes.
  The Wiki synchronizes from `develop`. Follow the
  [translation workflow](docs/translations.md) for interface text.
- For frontend changes, run `docker compose run --rm frontend` and commit
  the [generated assets and notices](docs/frontend-build.md). Check mobile
  and desktop layouts for visible changes.

With the development stack running, use these checks for PHP changes.
`test:setup` recreates the test databases. Check your test configuration first.

```sh
docker compose exec app composer test:setup
docker compose exec app composer test:parallel
docker compose exec app composer qa
```

See the [PHPUnit guide](docs/phpunit-test-infrastructure.md) for focused runs.
The QA command runs Rector, Easy Coding Standard, PHPStan and TwigCS.
CI compares statement coverage with the base revision.

## Open a pull request

Describe what changes for users and link related issues. Include verification
steps, results and any checks you skipped. Explain migration and recovery
steps when stored data changes. For documentation alone, check links and
examples. Complete only the applicable items in the pull request template.
