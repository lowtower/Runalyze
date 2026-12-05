# Incremental PHPStan modernization

Tracking issue: [#517](https://github.com/lowtower/Runalyze/issues/517).

## Establish the test-code inventory

Run in the Docker development environment after installing Composer dependencies:

```sh
docker compose exec -T app composer analyse:tests -- --error-format=table -v
```

For machine-readable output, warm the test cache separately so that the report contains only PHPStan JSON:

```sh
docker compose exec -T app composer cache:test:warmup
docker compose exec -T app vendor/bin/phpstan analyse --configuration=phpstan-tests.neon --error-format=json --no-progress > phpstan-tests.json
```

The dedicated `phpstan-tests.neon` configuration shares the existing analysis settings via `phpstan-common.neon` but does not load the production baseline. It uses the compiled Symfony test container so that test-only services such as `test.client` can be resolved without executing the PHPUnit bootstrap. The required `composer analyse` check retains its existing paths, level and baseline. The CI QA job requires the test analysis to pass at level 5 and uploads its JSON output even when findings are present. Inspect the report to distinguish analysis failures from code findings. The separate configuration allows the test container to be used without changing the production analysis.

The PHPUnit extension is already installed. Do not execute `tests/bootstrap.php` as a PHPStan bootstrap: it initializes the kernel, writes to the test database and clears caches. Resolve missing symbols using the existing autoloading, static discovery or analysis-only constants where justified. Fix findings in small batches and rerun affected tests. Keep both production and test analysis required in CI.

The initial inventory of 165 findings was reduced to zero, confirmed by [CI run 47355515062](https://github.com/lowtower/Runalyze/actions/runs/47355515062).

## Raise levels incrementally

Start with a dedicated level 6 inventory for `src/`, without the production baseline:

```sh
docker compose exec -T app composer analyse:src:level6 -- --error-format=table -v
```

For JSON output, warm the development cache separately:

```sh
docker compose exec -T app composer cache:dev:warmup
docker compose exec -T app vendor/bin/phpstan analyse --configuration=phpstan-src-level-6.neon --error-format=json --no-progress > phpstan-src-level-6.json
```

The CI check is required and publishes the JSON artifact `phpstan-src-level-6-inventory` on success or failure. Both level 5 checks remain required. The initial 394 findings were reduced to zero, confirmed by [CI run 47442374063](https://github.com/lowtower/Runalyze/actions/runs/47442374063). The dedicated scope deliberately does not inherit the production baseline: existing level 5 findings in `src/` must be classified alongside newly exposed level 6 findings, not hidden. Promote clean scopes to required checks after resolving their findings.

With `src/` level 6 required (PR #535), run the required level 6 analysis for `tests/` using the existing test container configuration:

```sh
docker compose exec -T app composer analyse:tests:level6 -- --error-format=table -v
```

For machine-readable output, warm the test cache separately:

```sh
docker compose exec -T app composer cache:test:warmup
docker compose exec -T app vendor/bin/phpstan analyse --configuration=phpstan-tests-level-6.neon --error-format=json --no-progress > phpstan-tests-level-6.json
```

The `phpstan-tests-level-6.neon` configuration includes `phpstan-tests.neon` and overrides only the analysis level. The CI check is required and publishes the JSON artifact `phpstan-tests-level-6-inventory` on success or failure. The initial 139 findings were reduced to zero, confirmed by [CI run 47504719367](https://github.com/lowtower/Runalyze/actions/runs/47504719367). Existing required production level 5, test level 5 and src level 6 checks remain unchanged. Do not execute the PHPUnit bootstrap for static analysis or add baseline entries to hide test findings.

## Smaller production scopes

Run the required level 6 analysis of `bin/`, `config/`, `lib/` and `public/` together, with the development container and without the production baseline:

```sh
docker compose exec -T app composer analyse:small-scopes:level6 -- --error-format=table -v
```

For machine-readable output:

```sh
docker compose exec -T app composer cache:dev:warmup
docker compose exec -T app vendor/bin/phpstan analyse --configuration=phpstan-small-scopes-level-6.neon --error-format=json --no-progress > phpstan-small-scopes-level-6.json
```

The configuration explicitly lists the extensionless PHP entry point `bin/console` in addition to the four directories. The tracked Symfony-generated `config/reference.php` remains in scope and produced no findings in the initial inventory. The initial inventory reported one finding (`variable.undefined` in `lib/jquery.form.include.php`) and zero global errors, confirmed by [CI run 47509070723](https://github.com/lowtower/Runalyze/actions/runs/47509070723). The legacy include was left behind when commit `1ac99a4` removed its `TrainingFormular` caller and introduced the Symfony/Twig activity form. PR #562 removed the obsolete include and its corresponding production baseline entry. The tracked-reference guard and activity-form browser tests passed, and the scoped inventory reported zero file findings and zero global errors in [CI run 47510258076](https://github.com/lowtower/Runalyze/actions/runs/47510258076). PHPUnit and coverage in that run were cancelled on PR closure; full CI must pass before merging the enforcement change. The CI step is required and uploads `phpstan-small-scopes-level-6-inventory` on success or failure. Existing required checks remain unchanged.

The tracked PHP file inventory at the start of this increment contains 34 files across these four scopes (including `bin/console`), 66 migration files, 82 plugin files and 780 files in `inc/`. Other entry points and tooling scripts, including `dashboard.php`, still need their own coverage review. These are repository file counts, not counts of files actually analyzed by PHPStan.

## Doctrine migrations

Run the required level 6 analysis of the 66 tracked PHP migration files separately, using the existing development container configuration without the production baseline:

```sh
docker compose exec -T app composer analyse:migrations:level6 -- --error-format=table -v
```

For machine-readable output:

```sh
docker compose exec -T app composer cache:dev:warmup
docker compose exec -T app vendor/bin/phpstan analyse --configuration=phpstan-migrations-level-6.neon --error-format=json --no-progress > phpstan-migrations-level-6.json
```

The CI step is required and publishes `phpstan-migrations-level-6-inventory` on success or failure. Migrations were outside the existing global PHPStan level 5 scope. The initial inventory contained nine findings and zero global errors ([CI run 47514088010](https://github.com/lowtower/Runalyze/actions/runs/47514088010)). All nine were resolved, with zero findings and zero global errors confirmed by [CI run 47515925729](https://github.com/lowtower/Runalyze/actions/runs/47515925729), including successful PHPUnit and coverage jobs. The fixes remove obsolete DBAL SQL logger calls, inject the existing climb score calculator, add return types and remove unused expressions. The migration factory smoke tests check instantiation and empty rollback methods; they do not execute historical data migrations. The namespace is already registered in Composer and Doctrine Migrations. Preserve historical SQL, migration identifiers, ordering, database prefix handling and upgrade/rollback behavior. Do not execute migrations merely to perform static analysis. Retain the existing historical migration qualification tests. Changes to the Rector and ECS scopes are separate decisions; do not mechanically rewrite historical migrations.

## Plugins

Run the required level 6 analysis of the 82 tracked PHP files in `plugins/` with the existing development container and without the production baseline:

```sh
docker compose exec -T app composer analyse:plugins:level6 -- --error-format=table -v
```

For machine-readable output:

```sh
docker compose exec -T app composer cache:dev:warmup
docker compose exec -T app vendor/bin/phpstan analyse --configuration=phpstan-plugins-level-6.neon --error-format=json --no-progress > phpstan-plugins-level-6.json
```

The CI step is required and publishes `phpstan-plugins-level-6-inventory` on success or failure. Existing required checks, including production level 5, remain unchanged. The initial inventory contained four findings and zero global errors ([CI run 47519381168](https://github.com/lowtower/Runalyze/actions/runs/47519381168)). All four were resolved by precise monthly statistics array and covariant InputBag PHPDocs, consistent with the existing StatisticsFilterFactory. [CI run 47520583030](https://github.com/lowtower/Runalyze/actions/runs/47520583030) confirmed zero findings and zero global errors, with successful PHPUnit, coverage, Rector, ECS and dependency audit checks. Existing tests and the production baseline remain unchanged.

## Level 7 inventory of clean scopes

PR #567 completed the required baseline-free level 6 checks for the eight previously selected directories. Defer the level 6 cleanup of legacy `inc/` and keep its existing global level 5 coverage. Inventory these clean scopes at level 7 independently of the legacy cleanup; do not raise the global minimum yet. Other first-party entry points remain a separate inventory task.

Each level 7 configuration includes its corresponding baseline-free level 6 configuration and overrides only the level. The test scope retains the compiled test container; production scopes retain the development container. `bin/console` remains explicitly included. The five CI steps are diagnostic and publish separate JSON artifacts on success or failure. Existing level 5 and level 6 checks remain required.

```sh
docker compose exec -T app composer analyse:src:level7 -- --error-format=table -v
docker compose exec -T app composer analyse:tests:level7 -- --error-format=table -v
docker compose exec -T app composer analyse:small-scopes:level7 -- --error-format=table -v
docker compose exec -T app composer analyse:migrations:level7 -- --error-format=table -v
docker compose exec -T app composer analyse:plugins:level7 -- --error-format=table -v
```

For machine-readable output, warm the corresponding container separately and use `vendor/bin/phpstan analyse --configuration=phpstan-<scope>-level-7.neon --error-format=json --no-progress`. CI artifacts are named `phpstan-<scope>-level-7-inventory`. Record file findings by identifier and directory, separate global analysis errors from source findings, and prioritize cleanup only after confirming the inventory. Promote individual clean scopes to required checks after validation.

Classify findings, resolve them using native types, precise PHPDoc and existing Rector rules where appropriate, and establish required higher-level checks for clean scopes. A scoped configuration must not inherit unrelated baseline entries without accounting for unmatched diagnostics. Keep the existing global check active. Raise the global minimum only once all scopes pass the next level.

| Scope | Level 5 required now | Level 6 | Level 7 | Levels 8–10 |
| --- | --- | --- | --- | --- |
| bin/ | Yes | Required | Diagnostic inventory | Not assessed |
| config/ | Yes | Required | Diagnostic inventory | Not assessed |
| inc/ | Yes | Deferred | Deferred | Not assessed |
| lib/ | Yes | Required | Diagnostic inventory | Not assessed |
| plugins/ | Yes | Required | Diagnostic inventory | Not assessed |
| public/ | Yes | Required | Diagnostic inventory | Not assessed |
| src/ | Yes | Required | Diagnostic inventory | Not assessed |
| tests/ | Yes | Required | Diagnostic inventory | Not assessed |
| migrations/ | Covered by required level 6 | Required | Diagnostic inventory | Not assessed |
| Other first-party PHP entry points | Inventory required | Not assessed | Not assessed | Not assessed |

Do not add blanket ignores, regenerate the baseline to hide defects, or weaken assertions. Each increment should pass PHPUnit, Rector, ECS and the applicable PHPStan checks. Update this inventory as checks become required; the table records configured scope, not independently verified passing results.
