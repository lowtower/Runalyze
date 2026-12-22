# Incremental PHPStan modernization

Tracking issues: [#517](https://github.com/lowtower/Runalyze/issues/517) up to level 7, [#723](https://github.com/lowtower/Runalyze/issues/723) for level 8 in production code, [#735](https://github.com/lowtower/Runalyze/issues/735) for level 8 in `inc/`.

## Required analysis

The consolidated setup uses three configurations. All share `phpstan-common.neon`. All three run at level 8. Production and tests do not load a baseline; only the legacy `inc/` scope retains the existing narrowly scoped baseline of one intentional trait-contract guard.

| Configuration | Level | Paths | Container | Baseline |
| --- | --- | --- | --- | --- |
| `phpstan.dist.neon` | 8 | `bin/`, `bin/console`, `config/`, `docker/worker-healthcheck.php`, `lib/`, `migrations/`, `plugins/`, `public/`, `src/` | dev | No |
| `phpstan-inc.neon` | 8 | `inc/` | dev | Existing legacy baseline |
| `phpstan-tests.neon` | 7 | `tests/`, `.github/scripts/` | test | No |

Run all three required checks in the Docker development environment after installing Composer dependencies:

```sh
docker compose exec -T app composer analyse
```

Run individual checks as needed:

```sh
docker compose exec -T app composer analyse:production
docker compose exec -T app composer analyse:inc
docker compose exec -T app composer analyse:tests
```

Each individual script warms the appropriate Symfony container. `composer qa` includes all three analyses, in addition to Rector, ECS and TwigCS. The separate test configuration resolves test-only services such as `test.client`. Do not execute `tests/bootstrap.php` as a PHPStan bootstrap: it initializes the kernel, writes to the test database and clears caches.

For machine-readable output, warm the containers separately so that the reports contain only PHPStan JSON:

```sh
docker compose exec -T app composer cache:dev:warmup
docker compose exec -T app composer cache:test:warmup
docker compose exec -T app vendor/bin/phpstan analyse --configuration=phpstan.dist.neon --error-format=json --no-progress > phpstan-production.json
docker compose exec -T app vendor/bin/phpstan analyse --configuration=phpstan-inc.neon --error-format=json --no-progress > phpstan-inc.json
docker compose exec -T app vendor/bin/phpstan analyse --configuration=phpstan-tests.neon --error-format=json --no-progress > phpstan-tests.json
```

CI runs all three checks as required steps and preserves PHPStan exit codes with `pipefail`. Once the containers have been warmed successfully, the checks run independently of one another, even if an earlier PHPStan scope fails. JSON reports are uploaded on success or failure as `phpstan-production-inventory`, `phpstan-inc-inventory` and `phpstan-test-inventory`.

## Historical milestones

The earlier separate level 5 and level 6 configurations were consolidated without reducing the previously required analysis scope or level. The extensionless `bin/console` remains explicitly included, as do the Doctrine migrations.

| Scope | Initial findings | Last confirmed clean inventory |
| --- | ---: | --- |
| Tests, level 5 | 165 | [47355515062](https://github.com/lowtower/Runalyze/actions/runs/47355515062) |
| src, level 6 | 394 | [47442374063](https://github.com/lowtower/Runalyze/actions/runs/47442374063) |
| Tests, level 6 | 139 | [47504719367](https://github.com/lowtower/Runalyze/actions/runs/47504719367) |
| bin, config, lib, public, level 6 | 1 | [47510258076](https://github.com/lowtower/Runalyze/actions/runs/47510258076) |
| Migrations, level 6 | 9 | [47515925729](https://github.com/lowtower/Runalyze/actions/runs/47515925729) |
| Plugins, level 6 | 4 | [47520583030](https://github.com/lowtower/Runalyze/actions/runs/47520583030) |

These runs predate the consolidation.

The legacy `inc/` scope started with 718 level 6 findings, all of them missing types: 340 `missingType.iterableValue`, 311 `missingType.return`, 47 `missingType.property`, 15 `missingType.parameter` and 5 `missingType.generics`. They were resolved without new baseline entries or ignores.

After the plugin and migration cleanup (#714), production had 151 level 7 findings left, nearly all of them in `src/`. They were resolved without baseline entries or ignores. The tests followed with 325 level 7 findings, about a third of them timestamps from `mktime()` and `strtotime()`, which are declared as `int|false`. The legacy `inc/` scope completed level 7 with 270 findings, a quarter of them in `FitActivity`.

Production completed level 8 with 510 findings, about two thirds of them method calls on values that may be `null`. They were resolved without baseline entries or ignores. That work also reduced the level 8 findings in `inc/` from 199 to 144. The legacy scope then completed level 8, again without new baseline entries or ignores.

The migration fixes removed obsolete DBAL SQL logger calls, injected the existing climb score calculator, and added return types. Historical SQL, migration identifiers, ordering, database prefix handling and upgrade/rollback behavior must remain intact. Do not execute historical migrations merely to perform static analysis.

## Raise levels incrementally

Use the appropriate configuration with a temporary command-line level override and explicit paths for inventories. For example, after warming the development container:

```sh
docker compose exec -T app vendor/bin/phpstan analyse --configuration=phpstan.dist.neon --level=9 src/ --error-format=table -v
```

For tests, warm the test container and use `phpstan-tests.neon`. For future legacy inventories, keep the required level 8 check active; do not let unrelated baseline entries hide findings or produce unmatched diagnostics in narrower scopes.

Classify findings, resolve them using native types, precise PHPDoc and existing Rector rules where appropriate, and establish required higher-level checks for clean scopes. Raise the configured minimum only once the applicable scope passes the next level. At develop revision `babed9f`, the inventory found 1,968 tracked PHP files and the extensionless `bin/console`. There is no root `dashboard.php`. The two coverage scripts are analysed with their tests, including the CLI reader. The worker healthcheck is analysed with production code. The remaining two PHP files outside these scopes are the tool configurations `ecs.php` and `rector.php`. Check their tool-specific class loading separately before including them.

Do not add blanket ignores, regenerate the baseline to hide defects, or weaken assertions. Each increment should pass PHPUnit, Rector, ECS and the applicable PHPStan checks.

The tests completed level 8 with 547 findings, nearly all of them entities and ids that could be `null` (#745, #746). `AbstractFixturesAwareWebTestCase` provides helpers that fail with a clear message instead: `idOf()`, `findExisting()`, `findSportOf()` and `findPluginOf()`. Use `findFresh()` to read an entity again after a request of the test client; it returns `null` if the entity was deleted.
