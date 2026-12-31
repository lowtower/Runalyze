# Two-factor authentication and API tokens

With two-factor authentication you need two things to log in: your password and a code from an authenticator app on your phone. Somebody who only knows your password cannot use your account. It is optional and every user decides for their own account.

## Enable it

You need an authenticator app that supports time-based codes (TOTP), for example Aegis, 2FAS, Google Authenticator or a password manager.

1. Open **Account settings → Change your password → Two-factor authentication**. If your last login was more than 30 minutes ago, you have to enter your password again.
2. Scan the QR code with the app, or enter the displayed key by hand.
3. Enter the six-digit code of the app and select **Enable two-factor authentication**.
4. Store the ten recovery codes in a safe place, separate from your phone. They are shown only once.

This logs you out in all other browsers. If you use upload scripts, they now need an [API token](#api-tokens).

## Log in

After your password, enter the current code of the app or one of your recovery codes. Each code works only once. After too many wrong codes, wait a moment before you try again.

If you select "Remember me", this browser does not ask for a code again until you log out or seven days have passed.

## Recovery codes

Each recovery code replaces a code of the app one time. The settings page shows how many are left. **Create new recovery codes** replaces all previous ones.

## New phone

1. While you still have the old phone, or with a recovery code, log in and disable two-factor authentication.
2. Enable it again and scan the new QR code with the new phone.

If you have lost both the phone and the recovery codes, ask the operator of your installation. Resetting the password does not help, because it does not disable two-factor authentication.

## API tokens

Scripts that upload activities cannot enter a code. They use an API token instead of the password:

1. Open **Account settings → Change your password → API tokens**.
2. Enter a name that tells you later which script uses the token, and select **Create API token**.
3. Copy the token. It is shown only once.
4. Replace the password in your script with the token. The username stays the same.

Replace `alice` and `runalyze.example.org` with your username and host. Enter the API token at the password prompt.

```sh
curl -u alice -X POST https://runalyze.example.org/api/import/activity \
  -F 'file1=@activity.fit'
```

- With two-factor authentication, the API rejects your password with HTTP 401. Without it, a token and the password both work. We recommend a token in either case, because it only gives access to the API.
- The list shows when each token was last used. Revoke tokens that you no longer need or that may have become known.
- Tokens stay valid when you change your password or disable two-factor authentication.

## For operators

- **Lost access:** after verifying the identity of the user, disable two-factor authentication on the account page of the administration. For administrators, follow the [operator recovery instructions](../two-factor-authentication.md#lost-device). The password stays unchanged.
- **Time:** the codes depend on the time. Keep the clock of the server synchronized. Differences of up to 30 seconds are accepted.
- **`APP_SECRET`** encrypts the secrets of the authenticator apps. If you change it, codes of the app no longer work. Affected users can log in with a recovery code and set up two-factor authentication again. API tokens and recovery codes are not affected.
- **Backups:** the account backup in the tools contains neither the second factor nor API tokens. A full system backup contains both and has to be restored together with the matching `APP_SECRET`.

Technical details: [two-factor-authentication.md](../two-factor-authentication.md)
