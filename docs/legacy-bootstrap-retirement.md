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
- [x] Review maintainer-provided tracked reference inventory from develop (initial baseline; FETCH_HEAD label only).
- [ ] Repeat tracked reference inventory at the current #620 head and after integration; verify dynamic and indirect consumers.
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

## Initial tracked reference inventory

The maintainer supplied 1,057 matching lines in 301 files (604 in 205 inc/ files, 45 in 15 src/ files, 407 in 80 test files, and one in phpunit.unit.xml.dist). The file identifies FETCH_HEAD, not its resolved SHA; its known locations agree with the recorded develop baseline. Counts are matching lines, not unique live calls; comments, imports, tests and modern DatasetConfiguration matches must be distinguished.

- The production inventory contains 13 direct Frontend constructions in eight controllers. The tools and JSON import controllers are assigned to Bundle 5. The other six controllers contain 11 direct constructions at the baseline.
- TranslatorRegistry references occur on 383 inc/ lines and 166 test lines. Most legacy consumers have optional translator fallbacks. No direct registry reference appears under src/ in this inventory.
- Legacy static configuration remains particularly common in activity views, dataset keys, time helpers and calculations. Modern activity configuration is already optional on many paths; remove fallback branches only after their callers supply the explicit dependencies.
- Model/Factory, static configuration persistence, legacy PDO and cache have shared contracts with Bundle 5. Do not edit them concurrently.
- No direct matching lines were found in plugins/, bin/ or public/; this is not proof of transitive independence. The shared athlete scope still uses SessionAccountHandler and LegacyTranslationScope.
- The full PHPUnit bootstrap and legacy database tests remain active. Preserve the existing standalone suite and legacy fixture behavior.

## First independent migration

Remove Frontend construction from CallController::windowsPlotSumDataAction(). SumPlotFactory already accepts Account, DBAL, explicit table prefix, translator and ConfigurationManager; weekly/monthly range calculations use explicit configuration, and the BasicEndurance target uses an explicitly supplied VO2max and pure target formula. Existing standalone SumPlotFactoryTest covers populated charts, unit conversion, explicit accounts and range handling. Extend the existing cold-process HTTP regression in CallControllerTest to check the monthly full-page and weekly XHR responses and verify that neither initializes legacy globals or the translator registry. Keep the remaining data-browser initialization and constructor dependencies.

Symfony remains 8.1.*. No dependency, schema, baseline or CI changes. Full validation remains pending.

## Search preparation

The sum-chart checkpoint passed CI and CodeQL at `d98b4476` with statement coverage of 91.8431% (+32 covered statements against develop). SearchResults now receives the table prefix explicitly from SearchController, which uses the existing `app.database_prefix` parameter via Symfony's Autowire attribute. The committed test environment supplies `runalyze_`, matching the existing unittest connection. The day duration is a typed class constant. All known SearchResults constructor calls were updated. The existing SearchResultsTest gains a custom-prefix SQLite regression for account-scoped race, tag, equipment and date filtering. Frontend stays in place for this checkpoint; rendering and remaining indirect dependencies must be verified before removing it. Bundle 5 service configuration is untouched.

## Search cold-start checkpoint

CI and CodeQL passed at `5f4b6380` (91.8569% statement coverage). SearchController no longer initializes Frontend and no longer needs token storage or the parameter bag. Reuse ActivityDataview's account-scoped distance formatting for actual race-result dataset cells; legacy example rendering remains unchanged. The existing standalone ActivityDataviewTest covers race distances with different account units and precision. SearchControllerTest now includes an isolated PHP process with a GET form and populated, date-filtered POST results, excluding a foreign-account row and checking that legacy constants and TranslatorRegistry remain uninitialized. This is a new validation checkpoint; CI must establish cold rendering and coverage before further migration. Other Frontend consumers remain.

## Plugin installation checkpoint

CI 49472194521 and CodeQL 49472194167 passed at `a79e2ca6`; cold search rendering is validated and statement coverage is 91.9234%. PluginController's installation action and non-configurable panel response no longer initialize Frontend. PluginDiscovery and PluginInstallationManager already use registries and account-scoped repositories; existing HTML helpers and settings URL generation used by these branches do not initialize legacy state. Existing PluginControllerTest gains a fresh-process regression for Sports panel installation, persisted active state, reload command, back link and non-configurable response. Plugin display, configurable panel/statistics handlers, and all-panels rendering remain separate checkpoints. Full CI is required to validate the new checkpoint.

## Configurable panel checkpoint

CI 49473918960 and CodeQL 49473918874 passed at `8ec8c24f` (91.9230% statement coverage). Reviewed all six configurable panel presenters and their selection/data providers: configuration uses injected storage, repositories, account configuration and clock/translator. Removed Frontend from the configurable panel branch in PluginController. Extended the existing cold-process HTTP regression with TagsSummary installation, configuration GET/POST, persisted timescale, targeted reload command, deactivation/reactivation and unchanged global-state assertions. Existing panel-specific tests remain unchanged. Statistics configuration and plugin display remain separate checkpoints; CI must validate this change.

## Statistics configuration checkpoint

CI 49500100863 and CodeQL 49500100880 passed at `a9111fcb`; configurable panel cold-process regression validated. Reviewed statistics configuration presenter methods and supporting account-scoped storage, tag selection and race settings. Remove Frontend from the statistics configuration response only; retain plugin display initialization. Extend the existing plugin cold-process regression with MonthlyStats (no settings, activation changes and reload) and Trainingszeiten (read, save, restore and persisted values). Continue asserting absence of legacy constants and TranslatorRegistry after requests. Full CI is required to validate this checkpoint. No changes to service configuration or parallel Bundle 5 paths.

## Plugin display preparation

CI 49503463550 and CodeQL 49503463112 passed at `01cc55a2`; configurable and non-configurable statistics configuration cold-process requests validated. The rendering audit found two concrete legacy fallbacks: race-result week links read the static general configuration through DataBrowserLinker, and the Rechenspiele panel calculates a missing marathon shape through BasicEndurance::getConst. Use the explicit owner's week start and timezone-neutral activity timestamp for race links. Use the existing TrainingRepository marathon shape calculation with account-local date and ConfigurationUpdater for missing Rechenspiele values, preserving the persisted fallback without a global cache. Existing presenter and HTTP tests cover explicit account arguments and owner-specific week links. Retain Frontend on plugin display until this checkpoint passes full CI; further cold rendering tests are required.

## Plugin display checkpoint

CI 49511442043 and CodeQL 49510149191 passed at `d984c173` (5,799 tests, 27,143 assertions, one skip; coverage gate passed). Remove the remaining Frontend construction from PluginController::pluginDisplayAction; keep shared controller constructor dependencies for other consumers. Extend the existing cold-process HTTP test with populated Sports, MonthlyStats and Trainingszeiten rendering, TagsSummary rendering, and rejection of a foreign plugin installation. Preserve all installation/configuration and cold-state assertions. Full CI is required to validate this checkpoint. RaceStatistics, Rechenspiele and other display paths still require targeted cold-rendering tests; shared and all-panels entry points remain separate.

## Race and training-load cold rendering

CI 49513228071 and CodeQL 49513227738 passed at `a0cf74e3` (5,799 tests, 27,147 assertions, one skip; coverage gate passed). Extend the existing cold-process HTTP regression with owned and foreign race results, an explicit Sunday week start, stored VO2max shape and an initially absent marathon-shape configuration. Check rendered race identity and week link, rendered VO2max, persistence of the calculated marathon shape and preservation of the foreign account's stored value. Retain all previous cold-state assertions. No production changes; full CI required. Numerical marathon-shape parity is covered separately by existing calculation tests; this HTTP checkpoint checks the real repository and persistence path, not every calculation edge case.

## All-panels checkpoint

CI 49515244133 and CodeQL 49515243954 passed at `8fd0a078` (5,799 tests, 27,147 assertions, one skip; coverage gate passed). Remove Frontend from Internal PluginController::contentPanelsAction; keep inherited dependencies until the remaining dashboard caller is migrated. The existing cold-process HTTP test now requests the all-panels fragment after individual plugin rendering, checks all six enabled installed panels, hidden and inactive states, foreign installation exclusion and populated Sports and Rechenspiele content. The existing internal controller tests remain unchanged. Goals is inactive in the new-account fixture; enabled Goals and populated equipment/body-value edge cases are not independently cold-tested by this checkpoint. Dashboard data browser and activity detail rendering remain separate, including coordination with Bundle 5 dataset paths. Full CI required.

## Authenticated data browser checkpoint

CI 49521005413 and CodeQL 49521005391 passed at `72ce4702` (5,799 tests, 27,147 assertions, one skip; coverage gate passed). Remove Frontend from CallController::dataBrowserAction and its now-unused constructor dependencies. The existing modern DataBrowserFactory, DatasetQuery/Projection, configuration and metadata paths already receive explicit account, connection, prefix and translator. Add a fresh-process regression to the existing CallControllerTest covering the modern and historical GET routes, populated default dataset, summary, explicit Sunday week navigation and foreign-account exclusion without initializing legacy globals. Keep settings and sum-chart regression independent of training fixtures. Full CI required; optional dataset keys, shared browser, other timezone scenarios and dashboard activity detail remain separate. Coordinate changes to the legacy dataset classes with Bundle 5.

## Dashboard checkpoint

CI 49529799043 and CodeQL 49529799116 passed at `30e132dc` (5,800 tests, 27,149 assertions, one skip; coverage gate passed). Replace the direct legacy ActivityContext construction in DefaultController with the existing ActivityPresentationContextFactory used by Activity ViewController; translate missing or foreign activity presentation into HTTP 404. Remove Frontend initialization from renderDashboard. Extend the existing populated cold-process DataBrowser regression to the dashboard full page and both historical XHR routes, checking the default statistic, panels, owner-scoped dataset, explicit selected activity and rejection of a foreign activity. Keep common constructor dependencies for a separate cleanup. Test runs are required to establish cold rendering; complex trackdata, sharing and timezone cases remain separate. No changes to Bundle 5 dataset paths.

## Plugin controller dependency cleanup

CI 49537948087 and CodeQL 49537948098 passed at `83b5766d` (5,800 tests, 27,149 assertions, one skip; coverage gate passed). All seven affected tabbed sections forward the explicit translator. The populated dashboard cold regression passes, including selected activity and foreign activity rejection. Reduce AbstractPluginsAwareController from eleven to five constructor dependencies; remove unused token storage and legacy service subscriber trait. Keep Doctrine, configuration, parameter bag and request stack only in controllers that use them. PluginController receives its response factory directly and reuses the explicit action request. Existing controller regression tests cover the affected routes, and full CI is required to validate container wiring. The dataset settings page remains the next independent bootstrap caller; coordinate legacy dataset changes with Bundle 5.

## Dataset settings checkpoint

CI 49539600644 and CodeQL 49539600573 passed at `9c858181` (5,800 tests, 27,149 assertions, one skip; coverage gate passed). Remove Frontend from SettingsController::datasetAction and replace unused token storage and parameter bag with the default DBAL connection and explicitly configured table prefix. Reuse DatasetContext, DbalDatasetMetadata and DatasetConfiguration defaults, and pass translator-bound key objects to Twig. The preview uses the explicit account configuration; its synthetic activity has no actual type ID instead of a translated string in the ID field. Forward the translator when building the VO2max icon legend. Add a cold-process HTTP regression to the existing settings test covering every dataset key, account heart rate and distance units, tag ownership and equipment preview. Existing form submission tests remain unchanged. No edits to Bundle 5 dataset paths; default ORM connection intentionally used for settings data. Full CI required; optional configurations and all preview values are not exhaustively asserted.

## Shared rendering privacy checkpoint

CI 49543998192 and CodeQL 49543998164 passed at `8bf34b8e` (5,801 tests, 27,150 assertions, one skip; coverage gate passed). Extend existing SharedControllerTest fresh-process checks to verify that TranslatorRegistry and DAY_IN_S are absent before and after the request. Exercise all three existing iframe map privacy modes in a fresh process, comparing the allowed map data against normal rendering. Extend shared athlete dataset coverage to both list visibility modes, owner imperial units, public title/distance columns and excluded private heart rate column. The DBAL fixtures use the existing committed fixture/cleanup pattern so both PHP processes can access them. Keep SharedAthleteRequest's existing isolated scope for now; this checkpoint validates post-request restoration rather than proving absence of all legacy accesses during rendering. Full CI required; no production changes and no edits to Bundle 5 paths.

## Shared sum chart checkpoint

CI 49549817185 and CodeQL 49549817197 passed at `c60b6862` (5,802 tests, 27,198 assertions, one skip; coverage gate passed). Public dataset and iframe privacy regressions validated. Move the weekly/monthly sum chart branch in SharedController::sharedUserAction outside SharedAthleteRequest: SumPlotFactory, SumChartQuery and SumChartData use explicit owner configuration, metadata, translator and UTC-local timestamp periods. The shared athlete list and activity rendering retain their scoped compatibility paths; SummaryTableProvider still constructs the legacy Dataset Context. Parameterize the existing shared sum chart regression for weeks and months and compare the entire chart payload between an authenticated visitor and a fresh anonymous process, preserving owner-only totals, public filtering and canonical navigation. No changes to chart calculations, privacy rules or Bundle 5 paths. Full CI required; target-distance chart variants and multi-timezone boundary scenarios are not exhaustively covered by this checkpoint.

## Summary table checkpoint

CI 49551783475 and CodeQL 49551783519 passed at `c4deaa00` (5,803 tests, 27,221 assertions, one skip; coverage gate passed). Replace the legacy summary Dataset Context and DefaultConfiguration in SummaryTableProvider with DatasetContext, explicit owner configuration, DBAL metadata on the existing ORM connection and DatasetConfiguration. Preserve ORM dataset ordering, summary column privacy, aggregation and comparison behavior. Select the VO2max aggregate alias from the explicit elevation correction flag instead of the legacy global key column. Extend populated cold plugin rendering to a monthly summary with explicit distance precision and corrected VO2max, and the existing shared year test to contrasting owner/visitor units. The public statistics opt-in still includes private activity aggregates as before. SharedAthleteRequest remains in place for the remaining render paths. Full CI required; no edits to Bundle 5 dataset paths.

## Shared athlete page checkpoint

CI 49557902680 and CodeQL 49557902574 passed at `83ac42cb` (5,803 tests, 27,221 assertions, one skip; coverage gate passed). Extend existing AccountLocalDate to represent owner wall-clock time, inject ClockInterface into DataBrowserFactory, and pass a timezone-neutral instant to the shared DataBrowserView. Use it for default month boundaries, current-day highlighting, title selection and year navigation; retain legacy/private browser defaults. Unknown/unavailable owner timezones fall back to UTC as before. Remove SharedAthleteRequest from the public athlete list branch, preserving list/statistics privacy and explicit account configuration. The public activity detail/iframe branch retains the scope. Extend existing DataBrowserFactoryTest with fixed New Year owner dates (Berlin, New York, invalid timezone) and SharedControllerTest with fresh-process owner start-date assertions and process-timezone restoration. Full CI required; other optional dataset columns and complex activity rendering remain separate.

## Shared iframe scope removal

Combined CI 49575854674 and CodeQL 49575854536 passed at `583175d0` (5,842 tests / 27,731 assertions / one skip, coverage gate passed). Shared athlete calendar and both bundles' integration validated. SharedController now invokes the existing rendering path without SharedAthleteRequest for iframe requests only. Keep the scope for full activity details. ActivityContextFactory, ActivityPresentationContextFactory, owner-specific ConfigurationManager/PrivacyGuard, explicit ActivityRoute configuration and Twig units already supply iframe dependencies. The existing dual privacy check and missing activity handling are preserved. Existing SharedControllerTest cases now exercise owner imperial units, owner New York timezone with a timezone-neutral activity date, map scroll preference and all three existing map privacy variants in both ordinary and fresh-process HTTP requests. Complex route trackdata, race-only positive visibility, and full activity view transitive dependencies remain separate checkpoints. Full CI required before retiring any compatibility APIs.

## Shared activity race result formatting

CI 49580300335 and CodeQL 49580300343 passed at `fdc36c93` (5,842 tests / 27,742 assertions / one skip, coverage gate passed). Iframe scope removal validated. Full activity view audit found that SectionMiscellaneousRow renders official race distance through RaceResult Dataview::officialDistance, which reads static configuration and calls Distance::format. Reuse the activity context's existing ActivityDataview::formatDistance for the official distance, preserving positive-distance rendering and account-specific units and precision. Existing TrainingViewTest now covers metric/imperial settings in the structured shared notes tab and checks official duration. Full activity rendering retains SharedAthleteRequest pending CI and further audit, particularly age grading at year boundaries and populated trackdata, weather and maps. No compatibility class is retired yet.

## Full shared activity scope removal candidate

The public and authenticated detail controllers construct age grading for the stored, timezone-neutral activity calendar year and explicitly carry the lookup reference year through ActivityPresentationContextFactory into the legacy Context. SectionMiscellaneousRow uses the context's offset instead of reading the PHP process year directly. Legacy callers without an explicit reference year retain their prior offset behavior. The lookup is absent if the birth year is not earlier than the race year. SharedController no longer invokes SharedAthleteRequest for the full page; iframe and full page share the same explicit owner rendering path. The compatibility class and its tests are retained pending a complete tracked reference audit. Extend the existing populated public activity HTTP regression with a January 1 race, a New York owner, a known birth year, and the expected race-age grade in an authenticated visitor response and fresh anonymous PHP processes in New York and Kiritimati. Retain the canonical URL, owner, partner privacy, and post-request global-state checks. Full CI is required to validate this candidate, including the remaining complex trackdata, map, weather and optional rendering paths. Do not merge before validation; no dependency, schema, baseline or CI rule changes.

## Populated full shared activity regression

CI 49594828350 and CodeQL 49594828478 passed at 77fe0aa0 (5,844 tests, 27,755 assertions, one skip; coverage gate and publication passed). The original full-detail race and timezone regression is validated. Extend the existing shared map privacy regression with a second full-detail rendering phase using owner Fahrenheit settings, weather, aligned GPS/time/distance/heart-rate/temperature trackdata and a pause with heart-rate details. Keep original iframe assertions, verify charts and the pause table in regular and fresh anonymous requests, and check that the temperature chart carries route linkage only when the map is public. Production code is unchanged; full CI is required to establish coverage of these additional paths. The compatibility class stays until the tracked caller audit is complete.

## Race-only public map privacy

CI 49599425283 and CodeQL 49599425573 passed at 9318986e (5,844 tests, 27,827 assertions, one skip; coverage gate and publication passed). The populated full-detail regression is validated. The race-only and never map privacy cases added at dd367904 now use matching race results in ORM and MariaDB fixtures, because iframe map visibility first checks the ORM activity context and then the presentation context. Existing ordinary and fresh-process iframe and full-detail checks remain unchanged. No production code is changed; full CI and the tracked caller audit remain prerequisites for deleting SharedAthleteRequest.

## Retire the shared activity request compatibility scope

CI 49602372148 and CodeQL 49602372157 passed at 0adf0ff4 (5,846 tests / 27,912 assertions / one skip, coverage gate and publication passed). The expanded race map privacy matrix is validated. Remove the unused SharedAthleteRequest class and its explicit service registration; retire its request-wrapper-specific tests while preserving direct nested translator/configuration and account resolver exception-restoration checks in TranslatorRegistryTest. Keep LegacyTranslationScope and SessionAccountHandler resolver APIs unchanged. The local environment has no tracked checkout and GitHub code search is not authoritative. Add a fail-closed tracked reference scan to the existing QA job, excluding only historical documentation under docs/, to verify that no executable or configuration references remain in the candidate checkout. This is an additional check, not a relaxation of any existing CI or coverage requirement. CI must pass before declaring the tracked audit complete; dynamic references not identifiable by class-name search require separate review. No dependency, baseline or schema changes.

## Retire the unused HTTP bootstrap class

CI 49607102732 and CodeQL 49607102897 passed at 633daa47 (5,845 tests / 27,897 assertions / one skip, coverage gate and publication passed). The retired shared activity scope tracked reference check passed. All previously identified direct HTTP bootstrap callers have been migrated across Bundles 5 and 6; the integrated ToolsController and JsonImportToolController have no Frontend references. Remove inc/class.Frontend.php as a candidate, retaining Composer's existing inc classmap and the independent full PHPUnit bootstrap, legacy constants, configuration, PDO, cache, timezone and account APIs. Add a fail-closed tracked whole-word reference check to the existing QA checkout, excluding historical docs. The new check must pass before declaring the class retirement complete; any matching non-code references must be reviewed rather than automatically ignored. Dynamic references are a separate audit limitation. No dependency, baseline, schema or existing quality threshold changes. Full CI is required to validate the retirement and regenerated classmap.

## Remaining legacy state inventory

CI 49610697428 and CodeQL 49610697396 passed at a9070b5e (5,845 tests / 27,897 assertions / one skip, coverage gate and publication passed). Both retired class guards passed; remove no further legacy API based solely on empty GitHub code search. The remaining account ID resolver in SessionAccountHandler, LegacyTranslationScope, Configuration::withIsolatedState and Timezone::setMysql/setPHPTimezone require a current tracked caller inventory. The QA job now logs matching paths and lines across the tracked checkout, excluding historical docs and the inventory workflow itself. A no-match result is allowed for this diagnostic step, but a grep error fails the job. The broader inventory records static account state, legacy DB/PDO, configuration, translator, correction factor and constant accesses for subsequent caller-by-caller migration. Matches include definitions, comments and tests, not just live callers. Review dynamic references separately. No production code, existing tests, baseline, schema, dependencies or existing quality thresholds are changed. This checkpoint deliberately retains all remaining APIs until the actual checkout inventory is reviewed; no local checkout is available.

## Retire unused timezone setters and scope service registration

CI 49613398095 and CodeQL 49613398081 passed at 9ecd4a80, including the tracked inventory and coverage gate. The tracked call-pattern inventory finds only definitions for Timezone::setMysql() and Timezone::setPHPTimezone(). Remove both methods and the obsolete DB import, leaving the timezone choice/validation methods untouched. The authenticated request listener already sets the PHP timezone directly; no database connection/session configuration is changed. Add a case-insensitive whole-word guard for the removed method names, including non-call references. The inventory also finds only the service declaration and test usage of LegacyTranslationScope (including Configuration::withIsolatedState); remove its unused explicit container registration but keep the class and its tests. The account ID resolver remains needed by JsonImporterTest, FieldFactoryTest, FactoryTest, CacheTest and TranslatorRegistryTest; retain it pending migration of those test fixtures. No tests removed, no schema, dependency, baseline or quality threshold changes. Full CI is required to validate this candidate; dynamically assembled names are outside a literal search.

## Retire the production account ID resolver

CI 49616403407 and CodeQL 49616403336 passed at 75cc3711 (5,845 tests / 27,897 assertions / one skip, coverage gate and all three retired API guards passed). The tracked inventory identified five test classes and no live production callers of SessionAccountHandler::withAccountIdResolver(). Move their temporary account ID overrides to a test-only LegacyAccountFixture. It snapshots the entire static account array using reflection, changes only the ID through the existing setter, and restores the original array in finally, including nested callbacks and failures. Preserve all prior assertions and add checks that the language survives the override. Delete the production resolver and its property, simplifying getId() to its existing fallback. Keep the remaining static account methods and translation scope. Add a case-insensitive tracked reference guard for the removed method and property. No schema, dependency, baseline or quality threshold changes. This test helper deliberately retains legacy state only for characterization fixtures; it is not a new production abstraction. Full CI is required to validate the changes; dynamically assembled names remain outside literal scans.

## Move legacy translation and configuration isolation into tests

CI 49619073619 and CodeQL 49619073531 passed at d6207519 (standalone 312 tests / 1,169 assertions; full 5,845 tests / 27,899 assertions / one skip, coverage gate and four reference guards passed). The tracked QA inventory identifies only the scope implementation, Configuration::withIsolatedState and two test callers (SharedControllerTest and TranslatorRegistryTest). Move the isolation to the Composer dev-autoloaded LegacyStateFixture, preserving translator registration/reset, all four configuration properties and nested callback/exception restoration. Remove the production class and method, retain Configuration::reset and all existing assertions, and replace the scoped diagnostic inventory with a fail-closed retired-name guard. The broader static state inventory remains diagnostic. No production schema, dependency, baseline or existing quality threshold changes. This does not remove the remaining Configuration facade or full PHPUnit bootstrap. Full CI is required; dynamic references and non-HTTP entry points remain a separate audit.
