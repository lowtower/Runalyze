# Legacy bootstrap retirement (Bundle 6)

Refs #367 and #479. Coordinate with Bundle 5 (#620).

## Baseline and verified scope

Initial base: develop at `8818bd16a1212bae4d95712de267a78d3ea7c3b4` (Bundle 4 integrated).
Bundle 5 was 39 commits ahead and zero behind at `ae3653355cc3517f647cd770b334b5c8dc22fe74`. Its current changed paths include service configuration, standalone PHPUnit configuration, cache APIs, dataset/database access, backup and cleanup services, recalculation and associated tests. Avoid editing these paths or their contracts concurrently without coordination.

| Entry point | Observed behavior | Retirement gate |
| --- | --- | --- |
| `public/index.php` | Symfony Runtime creates the kernel. | Preserve HTTP behavior; audit downstream controllers and legacy renderers. |
| `bin/console` | Symfony Runtime creates the console application and kernel. | Audit commands and message handlers individually; test without HTTP/session state. |
| `src/Kernel.php` | Loads environment-specific services and routes; registers compiler passes. | Do not move account-specific initialization into the kernel. |
| `inc/class.Frontend.php` | Sets translator registry, constants, autoload, cache, legacy PDO, account identity, PHP/MySQL timezone, static configuration, global VO2max correction and helper loading. | Retire each responsibility only when all its live consumers have migrated. |
| `tests/bootstrap.php` | Boots kernel and translator, defines constants, connects legacy PDO, recreates account fixtures, sets static identity, probes timezone database, clears cache and loads helpers. | Separate infrastructure requirements from pure unit tests; preserve fixture semantics and coverage. |
| `phpunit.unit.xml.dist` | Standalone suite uses only Composer autoload. | Extend existing suite after coordination with #620; no weakening of strict diagnostics. |
| `composer.json` | Classmap for inc/ (excluding inc/core/), PSR-4 mapping for Runalyze namespace to inc/core/. | Remove mappings only after all corresponding classes and references have moved. |

## Existing replacement paths

- `UserTimezoneListener` already applies the authenticated account's PHP timezone on kernel requests. This does not establish equivalence for shared pages, anonymous requests, workers or legacy PDO session timezone.
- `UserLocaleListener` and `UserLocaleSynchronizer` exist; inspect their contracts before removing translator registry initialization.
- Reuse the existing account entity, configuration manager/list/updater, DBAL repositories and request-scoped shared owner resolution rather than adding parallel abstractions.
- `SessionAccountHandler::withAccountIdResolver()` restores its previous resolver in a finally block; audit both resolver and static account-data consumers.
- `Timezone::setMysql()` still executes SQL through the legacy DB singleton. Verify Doctrine connection session timezone separately before removing it.

## Work plan

- [x] Inspect HTTP, console, kernel, legacy bootstrap, test bootstrap and autoload entry points at the recorded base.
- [x] Compare Bundle 5 changed paths against the starting base.
- [ ] Obtain tracked reference inventory at the exact base and current #620 head; classify HTTP, CLI, worker and test consumers.
- [ ] Migrate independent callers with existing services and regression tests.
- [ ] Verify explicit account identity, public owner separation, anonymous behavior and timezone semantics.
- [ ] Integrate validated Bundle 5 and repeat the reference audit.
- [ ] Retire obsolete initialization and classes, then adjust autoload and test fixtures.
- [ ] Validate standalone and full PHPUnit, Rector, ECS, TwigCS, PHPStan, dependency audit, CodeQL and coverage.

## Reference audit

GitHub code search has missed known definitions during Bundle 5; do not treat empty search results as proof of absence. Run tracked grep against both refs, including production, tests, configuration and scripts:

```sh
git grep -n -E 'Frontend|SessionAccountHandler|PDOforRunalyze|DB::|Configuration::|TranslatorRegistry|setGlobalFactor|setMysql\(|FRONTEND_PATH|define\.consts\.php' <ref> -- inc src plugins tests config bin public composer.json phpunit.xml.dist phpunit.unit.xml.dist
```

This is an initial broad inventory, not an exhaustive deletion proof. Review dynamic references and entry points outside these paths before removal. Preserve account-zero test fixtures and legacy connection session semantics until replacements are verified.

Symfony remains 8.1.*. No production code, dependency, schema, baseline or CI changes in this initial checkpoint.
