# Install RUNALYZE

RUNALYZE runs on a LAMP server with Apache, PHP-FPM and MariaDB. One cron job creates backups and posters, another one cleans up old files every night. You need neither Docker nor Redis.

Before preparing the server, [choose a stable 5.0 release](../lamp-installation.md#choose-a-release). The default branch, `develop`, is for development and tests.

1. Prepare a server with root access, a host name and an HTTPS certificate. Continuous integration tests the installation on Ubuntu 26.04 with PHP 8.5 and MariaDB 11.8.
2. Use the [automated installer](../lamp-installation.md#automated-installation) on a fresh, dedicated Ubuntu 26.04 server (amd64). For other setups follow the [manual instructions](../lamp-installation.md#install). Both create the database and the first administrator.
3. Check the [installation status](../lamp-installation.md#check-the-installation). Optionally add [weather and map keys](Configuration.md). Importing local files works without them.
4. Sign in, import an activity and test a [backup and its restoration](Backup-and-Restore.md) before you rely on the installation.

Public registration is closed by default. Set `USER_CAN_REGISTER=true` in `.env.local` if other people should create accounts themselves. This also requires working mail delivery through `MAILER_DSN`. To require acceptance of the instance operator's terms, configure them in [Administration](Configuration.md#registration).

> [!IMPORTANT]
> The terms for distributing or hosting the complete application are unresolved. Read [Licensing](Licensing.md) before you offer it to other people.

## Browser setup

If you prepared a new server manually and prefer to enter the first administrator's details in the browser, complete the server and application configuration before initializing the database. Leave public registration off. Enable setup only on a trusted HTTPS connection.

1. Create a private random setup key of at least 32 characters in a file outside the web root, readable by the web server user.
2. In `.env.local`, set `INSTALL_SETUP_SECRET_FILE` to the absolute path of that file and temporarily set `UPDATE_DISABLED=no`.
3. Open `/install` on the new server and enter the setup key, username, email and password. The installer uses the same checks, database initialization and Messenger setup as the console command. Sign in with the created administrator.
4. Set `UPDATE_DISABLED=yes` again, remove the setup key setting and file, and run the [installation status check](../lamp-installation.md#check-the-installation).

If creation of the first administrator fails after the schema was prepared, the account and its default data are rolled back. Correct the database problem and return to the installer with the same setup key and valid credentials. If the installer cannot inspect the database, it responds with an unavailable-service error. Do not initialize the database again. A partial schema import is not a pending administrator setup; inspect the error before continuing.

To try RUNALYZE on your own computer, use the [development setup](Development.md).

See [Troubleshooting](Troubleshooting.md) for common installation and runtime errors.
