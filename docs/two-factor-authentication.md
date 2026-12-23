# Two-factor authentication

Users can enable two-factor authentication under *Account settings → Change your password → Two-factor authentication*. It is optional. A login then requires the password and a code from an authenticator app (TOTP) or one of ten single-use recovery codes.

## Behaviour

- Enabling it requires a login within the last 30 minutes (`recent_authentication_lifetime`) and a valid code from the app. It ends all other sessions and invalidates existing remember-me cookies.
- The remember-me cookie is only issued after the second factor. A browser that is remembered does not ask for a code until the cookie expires.
- Wrong codes are throttled like wrong passwords (`login_throttling`). A code cannot be used twice.
- A password reset keeps two-factor authentication active.
- Administrators cannot manage it while impersonating an account.

## Import API

`/api` only supports a username and password. It therefore rejects accounts with two-factor authentication with status 401. External upload scripts of these accounts stop working.

## Lost device

The user can log in with a recovery code and disable two-factor authentication. If the recovery codes are lost as well, verify the identity of the user and run:

```sh
php bin/console runalyze:account:disable-two-factor <username>
```

## Storage and `APP_SECRET`

The table `account_two_factor` contains the secret of the app, encrypted with a key derived from `APP_SECRET`, and SHA-256 hashes of the recovery codes. It is not part of the account backups that users can create, but of a complete database backup.

Codes of the app are rejected after `APP_SECRET` has been changed, and an error is logged. Recovery codes keep working. Affected users have to disable and enable two-factor authentication again.
