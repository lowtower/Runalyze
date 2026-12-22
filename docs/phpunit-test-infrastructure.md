# PHPUnit test infrastructure

## Running tests

| Command | Infrastructure |
| --- | --- |
| `composer test:unit` | Composer dependencies only; no database or Redis services |
| `composer test:setup` | Recreates the dedicated MariaDB schemas and prepares the SQLite schema |
| `composer test` | Full integration suite, after test setup |
| `composer test:coverage-clover` | Same full suite with Xdebug and Clover coverage |

The full PHPUnit configuration initializes the test environment and timezone, but does not boot the Symfony kernel, connect to a database, seed accounts or clear an application cache. The existing timezone extension restores the default test timezone before each test. The standalone configuration continues to use Composer autoloading directly. CI checks the full bootstrap with database services absent and runs the unfiltered full suite with MariaDB and Redis available; the coverage gate and source scope are unchanged.

## Dependencies and groups

- Use plain PHPUnit `TestCase` with explicit dependencies or test doubles for unit tests. Data providers must not rely on a booted kernel or on shared database fixtures.
- Use `KernelTestCase` and `requiresKernel` for tests that actually need the Symfony container, and `requiresDoctrine` for Doctrine integration. Use `requiresClient` for HTTP integration. Use `requiresSqlite` where the SQLite-specific setup is necessary.
- The default ORM connection in the test environment uses SQLite, with Liip fixtures for the existing repository and web test base classes. Foreign keys are enforced on this connection, so deletions follow the `onDelete` rules of the entities, which match those of `inc/install/structure.sql`. The named `unittest` connection uses a separate MariaDB schema imported from `inc/install/structure.sql`. It exercises MariaDB-specific queries, backup SQL and the hybrid services configured in `config/services_test.php`. The `test_empty` environment uses its own MariaDB schema for installation checks.
- The existing `dependsOnOldDatabase` group marks legacy MariaDB integrations. It is not a unit-test selector. Several tests use both SQLite accounts and explicit MariaDB rows. Preserve the relevant dependency groups when refactoring these tests.
- The standalone suite deliberately remains an audited allowlist for now: current group labels are not a complete classification of all dependencies, and PHPUnit may evaluate data providers during test discovery even when a group filter subsequently excludes tests. Enroll tests after confirming their dependencies and standalone execution; replacing the list with group-based selection requires first proving equivalent isolation and coverage.

## Database fixtures

Create the account and related records explicitly in the connection being tested. Prefer distinct account identifiers and transactional fixtures with rollback in teardown; use the existing ORM fixture mechanism for SQLite. When a regression intentionally checks account zero or one, `MariaDbAccountFixture::replaceLegacyAccounts()` provides only those two accounts, requires an active transaction and must be rolled back by the caller. It must not be used to initialize the entire database. Retain the account-zero insertion/update sequence because of MariaDB auto-increment behavior.

Cold-process HTTP tests need committed fixture rows visible to the subprocess, or fixtures created inside that subprocess. Keep their explicit cleanup; do not extend a transaction across independent database connections. Tests asserting behavior without a caller transaction must create and clean up their own committed records.

`composer test:setup` remains responsible for recreating the disposable schemas, including removal of records left by interrupted test runs. Never direct it at an application database. SQLite and Liip are retained deliberately: replacing them would require verifying ORM/HTTP fixture behavior and measuring the costs of a migration. MariaDB-specific regressions must still run against MariaDB.

## Cache

The full bootstrap allocates a unique temporary legacy cache directory, exports it as `RUNALYZE_TEST_LEGACY_CACHE_DIRECTORY` for child processes and removes it when PHPUnit exits normally. Both test environments use this path; outside PHPUnit they default to a directory under their own kernel cache. The production legacy cache directory is not touched by the test bootstrap or database setup.

Use stubs for tests that do not exercise cache behavior. Cache regressions should use isolated temporary directories or the run-specific cache; keep explicit account/key invalidation and cleanup when intentionally sharing entries across HTTP requests and processes. A run-specific directory prevents stale entries from previous PHPUnit runs, not collisions between tests in the same run. Abrupt termination may leave temporary directories behind.

## Validation

The CI QA job runs the standalone suite and an explicit full-bootstrap smoke selection without database services. Full integration, installation, cold-process HTTP regressions, Rector, ECS, PHPStan and coverage comparison remain mandatory. The tracked dependency inventory in CI identifies named connections, groups, data providers, cache uses and subprocess consumers. It is a reference inventory, not proof of the absence of dynamically constructed dependencies.

The old Phpfastcache Files driver was replaced by a dedicated Symfony FilesystemAdapter. Cache values are disposable: the new backend uses a separate `legacy` namespace within the configured directory and does not read the previous file format. Deploy all cache consumers together (including workers); once the old version no longer runs, the old cache files may be removed. Keep the existing directory and its write permissions. Account invalidation still rotates a persisted generation; it does not physically delete old generations or guarantee transactional invalidation for concurrent in-flight database reads.

The previous bootstrap-free probe exposed two Phpfastcache vendor deprecations from its Files driver. Validate the removal with the full PHPUnit report rather than suppressing warnings in the bootstrap.
