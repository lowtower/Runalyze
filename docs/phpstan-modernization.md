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

After level 5 coverage is complete, use scoped runs such as:

```sh
vendor/bin/phpstan analyse --configuration=phpstan.dist.neon --level=6 src/
```

Classify findings, resolve them using native types, precise PHPDoc and existing Rector rules where appropriate, and establish required higher-level checks for clean scopes. A scoped configuration must not inherit unrelated baseline entries without accounting for unmatched diagnostics. Keep the existing global check active. Raise the global minimum only once all scopes pass the next level.

| Scope | Level 5 required now | Level 6 | Levels 7–10 |
| --- | --- | --- | --- |
| bin/ | Yes | Not assessed | Not assessed |
| config/ | Yes | Not assessed | Not assessed |
| inc/ | Yes | Not assessed | Not assessed |
| lib/ | Yes | Not assessed | Not assessed |
| plugins/ | Yes | Not assessed | Not assessed |
| public/ | Yes | Not assessed | Not assessed |
| src/ | Yes | Not assessed | Not assessed |
| tests/ | Yes | Not assessed | Not assessed |
| migrations/ (verify contents) | No | Not assessed | Not assessed |
| Other first-party PHP entry points | Inventory required | Not assessed | Not assessed |

Do not add blanket ignores, regenerate the baseline to hide defects, or weaken assertions. Each increment should pass PHPUnit, Rector, ECS and the applicable PHPStan checks. Update this inventory as checks become required; the table records configured scope, not independently verified passing results.
