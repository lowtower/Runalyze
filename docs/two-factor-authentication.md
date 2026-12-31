# Two-factor authentication

Users can enable two-factor authentication under *Account settings → Change your password → Two-factor authentication*. It is optional. A login then requires the password and a code from an authenticator app (TOTP) or one of ten single-use recovery codes.

## Behaviour

- Enabling it requires a login within the last 30 minutes (`recent_authentication_lifetime`) and a valid code from the app. It ends all other sessions and invalidates existing remember-me cookies.
- The remember-me cookie is only issued after the second factor. A browser that is remembered does not ask for a code until the cookie expires.
- Wrong codes are throttled like wrong passwords (`login_throttling`). A code cannot be used twice.
- A password reset keeps two-factor authentication active.
- Administrators cannot manage it while impersonating an account.

## Operation

- Run the migration `Version20261223120000` before starting the new version. It creates two empty tables and does not change existing accounts.
- Keep the clock of the server synchronized. Codes of the current, the previous and the next 30-second step are accepted.
- Do not change `APP_SECRET` without need, see [Storage and `APP_SECRET`](#storage-and-app_secret).

## Import API

Clients of `/api` authenticate with HTTP Basic. Instead of the password they can send an API token, which users create under *Account settings → Change your password → API tokens*.

Replace `alice` and `runalyze.example.org` with your username and host. Enter the API token at the password prompt.

```sh
curl -u alice -X POST https://runalyze.example.org/api/import/activity -F 'file1=@activity.fit'
```

- An account with two-factor authentication needs a token. Its password is rejected with status 401.
- Accounts without two-factor authentication can use a token or their password.
- A token is only valid for `/api` and its own account. It is shown once and stored as a SHA-256 hash.
- Wrong tokens are throttled like wrong passwords.
- Tokens stay valid when the password is changed or two-factor authentication is disabled. They can be revoked individually, and a suspended account cannot use them.

## Lost device

The user can log in with a recovery code and disable two-factor authentication. If the recovery codes are lost as well, verify the identity of the user. Replace `alice` with the verified username.

```sh
sudo -u www-data php bin/console runalyze:account:disable-two-factor alice
```

The operator command also works for an administrator account. It does not change the password, role or suspension state. The access audit records a change under *System*. Repeating the command after a successful recovery makes no further change.

## Storage and `APP_SECRET`

Tokens of the import API are stored in `account_api_token`. The table `account_two_factor` contains the secret of the app, encrypted with a key derived from `APP_SECRET`, and SHA-256 hashes of the recovery codes. Both tables are not part of the account backups that users can create, but of a complete database backup.

Codes of the app are rejected after `APP_SECRET` has been changed, and an error is logged. Recovery codes keep working. Affected users have to disable and enable two-factor authentication again.
