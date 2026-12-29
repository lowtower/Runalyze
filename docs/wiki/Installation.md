# Install RUNALYZE

RUNALYZE runs on a LAMP server with Apache, PHP-FPM and MariaDB. One cron job creates backups and posters, another one cleans up old files every night. You need neither Docker nor Redis.

Before preparing the server, [choose a stable 5.0 release](../lamp-installation.md#choose-a-release). The default branch, `develop`, is for development and tests.

1. Prepare a server with root access, a host name and an HTTPS certificate. Continuous integration tests the installation on Ubuntu 26.04 with PHP 8.5 and MariaDB 11.8.
2. Use the [automated installer](../lamp-installation.md#automated-installation) on a fresh, dedicated Ubuntu 26.04 server (amd64). For other setups follow the [manual instructions](../lamp-installation.md#install). Both create the database and the first administrator.
3. Optionally add [weather and map keys](Configuration.md). Importing local files works without them.
4. Sign in, import an activity and test a [backup and its restoration](Backup-and-Restore.md) before you rely on the installation.

If a step fails, start with [Troubleshooting](Troubleshooting.md) before repeating the installation.

Public registration is closed by default. Set `USER_CAN_REGISTER=true` in `.env.local` if other people should create accounts themselves. This also requires working mail delivery through `MAILER_DSN`.

> [!IMPORTANT]
> The terms for distributing or hosting the complete application are unresolved. Read [Licensing](Licensing.md) before you offer it to other people.

To try RUNALYZE on your own computer, use the [development setup](Development.md).
