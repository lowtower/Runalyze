# Troubleshoot RUNALYZE 5.0

For a LAMP installation, run the commands below from `/var/www/runalyze`. If you can sign in as an administrator, open **Administration → System** first. It shows pending migrations, directories that need write access and failed jobs. From the command line, run `sudo -u www-data php bin/console runalyze:system:status` for the same checks.

For [Docker development](#docker-development), use the commands at the end of this page. For an existing 4.3 installation, follow [Upgrade from v4.3](Upgrade-from-v4.3.md) on a separate copy.

## Installation stops

| Message or symptom | What to check |
| --- | --- |
| `Permission denied` when starting an installer script | If your release includes `deploy/lamp/install.sh`, compare `ls -l deploy/lamp/install.sh` with `git ls-files --stage -- deploy/lamp/install.sh`. Git should report `100755`. If the working copy lost the execute bit, restore it with `sudo chmod u+x deploy/lamp/install.sh` after verifying the file matches the release. |
| PHP version warning | The installer requires PHP 8.5 and recommends 8.5.14 or later. Compare `php -v` with the PHP-FPM version. A warning about an earlier 8.5 patch release alone does not stop installation. |
| Database connection refused | Check MariaDB and compare `DATABASE_HOST` and `DATABASE_PORT` in `.env.local` with the server. The [standard setup](../lamp-installation.md#install) uses TCP on `127.0.0.1:3306`. |
| Access denied for the database user | Test the same host, user and database with the command below. Enter the password at the prompt. If the query succeeds, check the credentials and server version in `.env.local`. |
| Database or user already exists, or the database prefix is in use | Stop and identify the existing installation. A previous attempt may already have created tables. Preserve the data and `.env.local`. Never rerun the fresh database installer against existing data. |
| First administrator setup is not pending | Check whether the account already exists or whether you are upgrading an existing installation. See [administrator promotion](../lamp-installation.md#administrators) for an activated account. |

```sh
sudo systemctl is-active mariadb
mariadb --protocol=TCP -h 127.0.0.1 -P 3306 -u runalyze -p runalyze -e 'SELECT VERSION()'
```

Use `sudo -u www-data php bin/console runalyze:install:check` only during fresh setup. It expects the database prefix to be unused. For a failed migration, keep the site in maintenance mode and follow [the recovery instructions](Updating.md).

## An application update stopped

If `runalyze:update` reports a migration failure, keep the site in maintenance mode and keep scheduled jobs paused. Do not retry an update if a migration may have committed a partial schema change. Review the error and [verify the backup](../lamp-installation.md#check-a-backup) saved before the update. A newer backup can contain the failed migration. Follow the [restore instructions](../lamp-installation.md#restore) when recovery is required.

## The site does not open or sign-in fails

```sh
sudo apache2ctl configtest
sudo systemctl is-active apache2 php8.5-fpm
sudo tail -n 40 /var/log/apache2/runalyze_error.log
sudo ls -lt var/log/
```

- **Apache fails to start.** Fix the first configuration error. Check the certificate and key paths in the [virtual host](../../deploy/lamp/apache.conf). A successful configuration check prints `Syntax OK`.
- **HTTP 400 or a redirect loop.** Check the public host name against Apache's `ServerName`, `MAIL_LOCALDOMAIN` and `SYMFONY_TRUSTED_HOSTS`. A [reverse proxy](../lamp-installation.md#reverse-proxy) must preserve the host name and connect to HTTPS on port 443.
- **HTTP 500.** Match the request time to the Apache log and `var/log/symfony-<date>.log`. For permission errors, check the affected directory as `www-data`. Only `data` and `var` need write access. Run console commands as `www-data`.
- **Sign-in returns to the login page.** Use the HTTPS URL. Check that `www-data` can write to `data/sessions`. For a rejected authenticator code, see the [login FAQ](FAQ.md#login).
- **Activation email never arrives.** The default `MAILER_DSN=null://null` discards mail. Configure SMTP and `MAIL_SENDER`, then send a test message from **Administration → System**.

## An import fails or data is missing

| Symptom | Next step |
| --- | --- |
| FIT imports fail | Try a known working FIT file. If all fail, check `FIT_DECODER_PATH` and whether `www-data` can execute the decoder. If only one fails, check `var/log/activity_uploads-<date>.log` for that upload. |
| The Perl FIT reader reports `perl: warning: Setting locale failed` | Run `sudo -u www-data locale -a` and compare the available locales with `LANG` and `LC_*` in the PHP worker environment. Configure an installed locale and retry the import. |
| Only TomTom files fail | Check the [TTBIN converter](../lamp-installation.md#tomtom-files) and `TTBIN_PATH`. |
| The upload API returns HTTP 401 | With two-factor authentication, use an [API token](Two-Factor-Authentication.md#api-tokens). |
| Weather or route names are missing | Check the [provider settings](Configuration.md#optional-services-and-api-keys) and `var/log/external_services-<date>.log`. After a connection failure, wait at least 60 seconds before retrying. |

Check the default decoder with the command below. A successful check prints `Executable`. If you use the Perl reader or another location, substitute the [configured path](Configuration.md#programs).

```sh
sudo -u www-data test -x /usr/local/bin/fit-decoder && echo Executable
```

## Backup or poster jobs do not finish

The standard cron job checks both queues every minute. If the poster tool is missing entirely, check the [poster dependencies](../lamp-installation.md#posters) first.

```sh
sudo systemctl is-active cron
sudo -u www-data php bin/console messenger:stats
sudo -u www-data php bin/console messenger:failed:show
```

If the queue does not drain, compare `/etc/cron.d/runalyze` with the [supplied cron file](../../deploy/lamp/crontab) and check `var/log/queue-<date>.log`. Inspect the failure before retrying a job. If signatures fail after a restore, check that the original [application secret](Configuration.md#application-secret) was restored with the database.

An account export under **Tools** covers one account. For recovery of the entire installation, use a [full backup](Backup-and-Restore.md).

## Docker development

Run these commands from the checkout with the same Compose options you used at startup.

```sh
docker compose ps -a
docker compose logs --tail=100 app worker db
```

Wait for `RUNALYZE started` in the app log. On a fresh setup, the worker can restart until you [initialize the database](Development.md#new-database). For an existing database, [inspect migration status](Development.md#existing-development-database) instead. Check activation messages in [Mailpit](http://localhost:8025).

## Reporting a problem

Include the failing step, the time of the failure, the Git revision and the relevant error message. Remove credentials, tokens, personal details and GPS data. Keep `.env.local`, backups and raw logs private.
