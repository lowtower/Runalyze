# Administration interface proposal

[Tracking issue #611](https://github.com/lowtower/Runalyze/issues/611)

Self-hosted operators need to find accounts, review sign-in status, suspend or restore access to regular user accounts, and see a small set of instance health indicators. The proposal uses the existing Runalyze session, Symfony controllers and forms, Twig layout, and Doctrine ORM.

## Repository constraints

- The default web firewall authenticates `Account` through the existing form login. `ROLE_ADMIN` inherits `ROLE_USER`. The external activity import uses a separate, stateless HTTP Basic firewall. Both firewalls use `AccountChecker`. [Security configuration](../config/packages/security.php) · [Account checker](../src/CoreBundle/Services/AccountChecker.php)
- `Account::isEnabled()` currently recognizes both a null and an empty activation hash as activated. Registration cleanup has its own query for old rows with a non-null activation hash. A suspension therefore needs an independent persisted state and a regression test covering that cleanup. [Account entity](../src/CoreBundle/Entity/Account.php) · [Account repository](../src/CoreBundle/Repository/AccountRepository.php)
- The existing support switch requires the target account's `allow_support` setting. An impersonated token must be denied access to the administration area even when the target account has an admin role. [Support switch listener](../src/CoreBundle/EventListener/SwitchUserListener.php)
- The maintenance listener uses an exact route-name allowlist that includes the name `admin`. Give the new routes distinct names such as `admin_overview` so they follow the existing maintenance response. Administrator provisioning and recovery use the CLI workflow below. [Maintenance listener](../src/CoreBundle/EventListener/MaintenanceListener.php)

## 1. Protected account directory

Use a thin Symfony controller with attribute routes under `/admin`, Twig templates under `templates/admin/`, and a query in `AccountRepository` for the paginated list. Add an Administration link in the existing account menu. Use the same access rules for navigation and direct requests. Every admin page and action requires `ROLE_ADMIN`, full authentication, and a session outside support impersonation. [Route imports](../config/routes.php) · [Account menu](../templates/base_logged_in.twig)

| Route | Purpose |
| --- | --- |
| `GET /admin` | Entry point with links to Accounts and, once available, System. |
| `GET /admin/accounts` | Paginated list with username or email search and role and status filters. |
| `GET /admin/accounts/{id}` | Account details with the available actions and current status. |

List the username, role, status, registration date, and last access. Show email on the detail page. Label the existing `lastaction` value as last access since it is updated during authenticated requests. Select the view fields explicitly and keep responses private. The account views are limited to operational metadata. [Last access listener](../src/CoreBundle/EventListener/AccountLastActionListener.php)

Add a Symfony console command, provisionally `runalyze:admin:promote <username>`, to promote an explicitly selected, existing activated account. Document how a self-hosted operator invokes it in the application container to provision the first administrator or recover access. Handle repeated promotion as a no-op and report missing or ineligible accounts clearly.

## 2. Suspend and restore access

Add a Doctrine migration for independent suspension state and an audit record. Treat existing accounts as unsuspended. Show an activated regular user as Active or Suspended and a pending registration as Pending activation. Keep the two states independent in storage and derive the visible status consistently.

Expose dedicated POST actions on the account detail page. Use a Symfony form with CSRF protection and a confirmation that names the account and action. Check the target's eligibility on the server. In the first release, suspension applies to activated regular user accounts. Store each actual state transition and its audit record in a single transaction. Record the actor and target IDs, action, and timestamp. Serialize competing changes to the same account so a retry or double submission does not produce duplicate events.

Use the suspension state in both authentication firewalls. For already authenticated requests, validate the refreshed account and make the session stale when access is revoked. Bind browser sessions and remember-me cookies to a persisted authentication version, or an equivalent revocation mechanism, so an old credential remains invalid after restoration. Require a fresh login after restoring access. Define suspension as a sign-in control. Public activity visibility is determined by the account's sharing settings.

The audit trail contains operational metadata. Audit retention and an optional history view are open design questions. Additional actions such as account deletion, browser-based role changes, and initiating support switches can be proposed independently.

## 3. Read-only system page

Use `GET /admin/system` for application version, whether registration is enabled, database reachability, and the number of failed Messenger messages. Keep checks bounded, and show an explicit Unknown or Unavailable state when a check cannot complete. The count of failed messages is a report on recorded failures. Container health is observable through the existing Docker health checks. The page renders only summary values. [Messenger configuration](../config/packages/messenger.php) · [Production Compose](../docker-compose.prod.yaml)

## Verification for implementation

- Add HTTP tests with the existing fixtures for anonymous, regular, fully authenticated admin, remember-me admin, and impersonated sessions. Cover menu visibility, direct requests to all admin routes, and the production maintenance response.
- Test search, stable pagination, status display for null and empty activation hashes, and the exact fields returned to templates. Verify the migration on a database with pre-existing accounts and the configured table prefix.
- Exercise suspension with an active session, a remember-me cookie, and an API import request. Restore the account and verify that old browser authentication stays invalid. Cover rejected CSRF tokens, ineligible targets, concurrent submissions, audit rollback, and registration cleanup.
- Simulate an unavailable status provider and verify that the system page reports degraded checks with no sensitive response details.

Use the repository's PHPUnit and QA commands for the implementation changes. Develop against `develop` using the existing branch and CI workflow. [HTTP test fixtures](../tests/CoreBundle/DataFixtures/AbstractFixturesAwareWebTestCase.php) · [Development and release workflow](../docker/README.md#branch-and-release-workflow)
