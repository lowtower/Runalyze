# PHPUnit test infrastructure

## Running tests

| Command | Infrastructure |
| --- | --- |
| `composer test:unit` | Composer dependencies only; no database service |
| `composer test:setup` | Recreates the dedicated MariaDB schemas and prepares the SQLite schema, also for each process of the parallel commands |
| `composer test` | Full integration suite, after test setup |
| `composer test:parallel` | Same full suite in one process per processor, after test setup |
| `composer test:coverage-clover` | Same as `composer test:parallel`, with Xdebug and Clover coverage |

The full PHPUnit configuration initializes the test environment and timezone, but does not boot the Symfony kernel, connect to a database, seed accounts or clear an application cache. The existing timezone extension restores the default test timezone before each test. The standalone configuration continues to use Composer autoloading directly. CI checks the full bootstrap with database services absent and runs the unfiltered full suite with MariaDB available; the coverage gate and source scope are unchanged.

The parallel commands use [ParaTest](https://github.com/paratestphp/paratest). It sets `TEST_TOKEN` in each process, and the test configuration adds it to the names of the MariaDB databases, the SQLite file, the data directory and the cache pools. Tests must not write to other fixed paths.

`composer test:setup` prepares databases for one process per processor, like ParaTest starts them, and grants the test user access to them. For another number, use the same value for both: `TEST_PROCESSES=12 composer test:setup` and `composer test:parallel -- --processes=12`.

## Dependencies and groups

- Use plain PHPUnit `TestCase` with explicit dependencies or test doubles for unit tests. Data providers must not rely on a booted kernel or on shared database fixtures.
- Use `KernelTestCase` and `requiresKernel` for tests that actually need the Symfony container, and `requiresDoctrine` for Doctrine integration. Use `requiresClient` for HTTP integration. Use `requiresSqlite` where the SQLite-specific setup is necessary.
- The default ORM connection in the test environment uses SQLite, with Liip fixtures for the existing repository and web test base classes. Foreign keys are enforced on this connection, so deletions follow the `onDelete` rules of the entities, which match those of `migrations/structure.sql`. The named `unittest` connection uses a separate MariaDB schema imported from `migrations/structure.sql`. It exercises MariaDB-specific queries, backup SQL and the hybrid services configured in `config/services_test.php`. The `test_empty` environment uses its own MariaDB database for installation and upgrade checks. The test setup leaves it empty, and the tests create the tables they need.
- The existing `dependsOnOldDatabase` group marks legacy MariaDB integrations. It is not a unit-test selector. Several tests use both SQLite accounts and explicit MariaDB rows. Preserve the relevant dependency groups when refactoring these tests.
- The standalone suite deliberately remains an audited allowlist for now: current group labels are not a complete classification of all dependencies, and PHPUnit may evaluate data providers during test discovery even when a group filter subsequently excludes tests. Enroll tests after confirming their dependencies and standalone execution; replacing the list with group-based selection requires first proving equivalent isolation and coverage.

## Database fixtures

Create the account and related records explicitly in the connection being tested. Prefer distinct account identifiers and transactional fixtures with rollback in teardown; use the existing ORM fixture mechanism for SQLite. When a regression intentionally checks account zero or one, `MariaDbAccountFixture::replaceLegacyAccounts()` provides only those two accounts, requires an active transaction and must be rolled back by the caller. It must not be used to initialize the entire database. Retain the account-zero insertion/update sequence because of MariaDB auto-increment behavior.

Cold-process HTTP tests need committed fixture rows visible to the subprocess, or fixtures created inside that subprocess. Keep their explicit cleanup; do not extend a transaction across independent database connections. Tests asserting behavior without a caller transaction must create and clean up their own committed records.

`composer test:setup` remains responsible for recreating the disposable schemas, including removal of records left by interrupted test runs. Never direct it at an application database. SQLite and Liip are retained deliberately: replacing them would require verifying ORM/HTTP fixture behavior and measuring the costs of a migration. MariaDB-specific regressions must still run against MariaDB.

## Validation

The CI QA job runs the standalone suite and an explicit full-bootstrap smoke selection without database services. Full integration, installation, cold-process HTTP regressions, Rector, ECS, PHPStan and coverage comparison remain mandatory.

The previous bootstrap-free probe exposed two Phpfastcache vendor deprecations from its Files driver. Validate the removal with the full PHPUnit report rather than suppressing warnings in the bootstrap.

## SRTM test tiles

`GeoTiffTest` reads five SRTM4 tiles from CGIAR. Their license does not allow redistribution, so they must not be committed. `composer download:tif-testfiles` downloads them to `data/srtm/` (about 130 MB, 360 MB extracted). The CI does the same and caches them. The tests are skipped without the tiles.
