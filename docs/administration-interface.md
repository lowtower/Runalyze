# Administration interface proposal

[Tracking issue #611](https://github.com/lowtower/Runalyze/issues/611)

Self-hosted operators need to find accounts, review sign-in status, suspend or restore access to regular user accounts, and see a small set of instance health indicators. The proposal uses the existing Runalyze session, Symfony controllers and forms, Twig layout, and Doctrine ORM.

## Repository constraints

- The default web firewall authenticates `Account` through the existing form login. `ROLE_ADMIN` inherits `ROLE_USER`. The external activity import uses a separate, stateless HTTP Basic firewall. Both firewalls use `AccountChecker`. [Security configuration](../config/packages/security.php) · [Account checker](../src/CoreBundle/Services/AccountChecker.php)
- `Account::isEnabled()` currently recognizes both a null and an empty activation hash as activated. Registration cleanup has its own query for old rows with a non-null activation hash. A suspension therefore needs an independent persisted state and a regression test covering that cleanup. [Account entity](../src/CoreBundle/Entity/Account.php) · [Account repository](../src/CoreBundle/Repository/AccountRepository.php)
- The existing support switch requires the target account's `allow_support` setting. An impersonated token must be denied access to the administration area even when the target account has an admin role. Switching and returning are only possible through `POST /switch-user` with a CSRF token. [Impersonation voter](../src/CoreBundle/Security/ImpersonationVoter.php)
- The maintenance listener uses an exact route-name allowlist that includes the name `admin`. Give the new routes distinct names such as `admin_overview` so they follow the existing maintenance response. [Maintenance listener](../src/CoreBundle/EventListener/MaintenanceListener.php)

## 1. Protected account directory

Use a thin Symfony controller with attribute routes under `/admin`, Twig templates under `templates/admin/`, and a query in `AccountRepository` for the paginated list. Add an Administration link in the existing account menu. Use the same access rules for navigation and direct requests. Every admin page and action requires `ROLE_ADMIN`, a password entered within the last 30 minutes (`recent_authentication_lifetime`), and a session outside support impersonation. An older login leads to a form that only asks for the password and then returns to the requested page. A form submitted with an older login is not executed and must be submitted again. [Route imports](../config/routes.php) · [Account menu](../templates/base_logged_in.twig)

| Route | Purpose |
| --- | --- |
| `GET /admin` | Entry point with links to Accounts and, once available, System. |
| `GET /admin/accounts` | Paginated list with username or email search and role and status filters. |
| `GET /admin/accounts/{id}` | Account details with the available actions and current status. |

List the username, role, status, registration date, and last access. Show email on the detail page. Label the existing `lastaction` value as last access since it is updated during authenticated requests. Select the view fields explicitly and keep responses private. The account views are limited to operational metadata. [Last access listener](../src/CoreBundle/EventListener/AccountLastActionListener.php)

### Create the first administrator during installation

The browser installer currently checks prerequisites, prepares the database and filesystem, then directs the operator to public registration. Production Compose disables the browser installer and uses an explicit database installation command. Public registration is disabled by default in production. [Browser installer](../src/CoreBundle/Controller/InstallController.php) · [Installation finish page](../templates/system/install.html.twig) · [Production Compose](../docker-compose.prod.yaml) · [Production database preparation](../docker/prepare-production-database.sh)

Use one application service for both installation entry points. Run it after schema and runtime preparation. It validates the operator-selected username, email, and password and creates an active account with `ROLE_ADMIN`. Reuse Symfony password hashing and the existing account initialization for default settings, sports, and equipment. The operator can sign in through the normal login as soon as setup succeeds, even when public registration and mail delivery are disabled. [Account initialization](../src/CoreBundle/Component/Account/Registration.php)

| Installation entry point | Proposed flow |
| --- | --- |
| Browser installer | Authorize the operator with a deployment-provided, one-time setup secret. After the prerequisite checks, collect the first administrator's details in a CSRF-protected POST form. Redirect to normal sign-in on success. |
| Production Compose | Include account creation in the explicit one-shot `install` workflow. Supply the username and email as install inputs and read the password from a secret file available to the installation container. Validate inputs before schema changes. The default `check` and upgrade `migrate` actions handle schema operations. |

Permit account creation only in a verified fresh-install state. An empty account table is insufficient to identify a new installation. Treat database connection and schema verification errors as setup failures. Serialize competing setup requests and commit the account, its default data, and completion of the one-time setup together. A failed account transaction can be retried through the authorized setup flow after the schema has been verified. This retry starts at account creation because MariaDB schema changes may have committed already. After successful setup, subsequent attempts preserve the existing admin and credentials. Keep setup secrets and passwords out of command-line arguments, logs, installer output, and persisted session data. [Production installation workflow](../docker/README.md#production-database-installation-and-migration)

For existing installations and admin recovery, provide a separate operator CLI command, provisionally `runalyze:admin:promote <username>`, that promotes an explicitly selected, activated account. Treat repeated promotion as a no-op.

An account that has lost its second factor is recovered with `runalyze:account:disable-two-factor <username>`, see [Two-factor authentication](two-factor-authentication.md#lost-device).

## 2. Suspend and restore access

Add a Doctrine migration for independent suspension state and an audit record. Treat existing accounts as unsuspended. Show an activated regular user as Active or Suspended and a pending registration as Pending activation. Keep the two states independent in storage and derive the visible status consistently.

Expose dedicated POST actions on the account detail page. Use a Symfony form with CSRF protection and a confirmation that names the account and action. Check the target's eligibility on the server. In the first release, suspension applies to activated regular user accounts. Store each actual state transition and its audit record in a single transaction. Record the actor and target IDs, action, and timestamp. Serialize competing changes to the same account so a retry or double submission does not produce duplicate events.

Use the suspension state in both authentication firewalls. For already authenticated requests, validate the refreshed account and make the session stale when access is revoked. Bind browser sessions and remember-me cookies to a persisted authentication version, or an equivalent revocation mechanism, so an old credential remains invalid after restoration. Require a fresh login after restoring access. Define suspension as a sign-in control. Public activity visibility is determined by the account's sharing settings.

The audit trail contains operational metadata. Audit retention and an optional history view are open design questions. Additional actions such as account deletion, browser-based role changes, and initiating support switches can be proposed independently.

## 3. Read-only system page

Use `GET /admin/system` for application version, whether registration is enabled, database reachability, and the number of failed Messenger messages. Keep checks bounded, and show an explicit Unknown or Unavailable state when a check cannot complete. The count of failed messages is a report on recorded failures. Container health is observable through the existing Docker health checks. The page renders only summary values. [Messenger configuration](../config/packages/messenger.php) · [Production Compose](../docker-compose.prod.yaml)

## Verification for implementation

- Test browser and production Compose installation from a fresh database. Cover immediate admin login with public registration disabled, the initialized account defaults, missing or invalid setup authorization, rollback and retry after schema preparation, concurrent attempts, repeated setup, and upgrade of an existing instance.
- Add HTTP tests with the existing fixtures for anonymous, regular, fully authenticated admin, remember-me admin, and impersonated sessions. Cover menu visibility, direct requests to all admin routes, and the production maintenance response.
- Test search, stable pagination, status display for null and empty activation hashes, and the exact fields returned to templates. Verify the migration on a database with pre-existing accounts and the configured table prefix.
- Exercise suspension with an active session, a remember-me cookie, and an API import request. Restore the account and verify that old browser authentication stays invalid. Cover rejected CSRF tokens, ineligible targets, concurrent submissions, audit rollback, and registration cleanup.
- Simulate an unavailable status provider and verify that the system page reports degraded checks with no sensitive response details.

Use the repository's PHPUnit and QA commands for the implementation changes. Develop against `develop` using the existing branch and CI workflow. [HTTP test fixtures](../tests/CoreBundle/DataFixtures/AbstractFixturesAwareWebTestCase.php) · [Development and release workflow](../docker/README.md#branch-and-release-workflow)
