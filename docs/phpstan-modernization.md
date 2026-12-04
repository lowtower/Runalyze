# Incremental PHPStan modernization

Tracking issue: [#517](https://github.com/lowtower/Runalyze/issues/517).

## Establish the test-code inventory

Run in the existing PHP development environment after installing Composer dependencies:

```sh
composer cache:dev:warmup
vendor/bin/phpstan analyse --configuration=phpstan.dist.neon --level=5 --error-format=table tests/
```

This explicit path overrides the configured analysis paths for this invocation. Existing production baseline entries may therefore be reported as unmatched; distinguish those diagnostics from test-code findings. Do not remove production baseline entries on the basis of a scoped run. For a combined inventory, run:

```sh
vendor/bin/phpstan analyse --configuration=phpstan.dist.neon --level=5 bin/ config/ inc/ lib/ plugins/ public/ src/ tests/
```

The existing required `composer analyse` check remains unchanged until the expanded scope passes. The PHPUnit extension is already installed. Investigate test-specific bootstrap and container requirements before adding any exclusions. Fix actual findings in small batches, rerun affected tests, and enable `tests/` in the required configuration when green.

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
| tests/ | No | Not assessed | Not assessed |
| Other first-party PHP entry points | Inventory required | Not assessed | Not assessed |

Do not add blanket ignores, regenerate the baseline to hide defects, or weaken assertions. Each increment should pass PHPUnit, Rector, ECS and the applicable PHPStan checks. Update this inventory as checks become required; the table records configured scope, not independently verified passing results.
