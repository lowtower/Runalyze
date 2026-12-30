# FAQ

## General

**Is this fork production-ready for my installation?**
Version 5.0.0 has not been released yet. It is a single-maintainer fork, run for
personal use, provided as-is and without warranty. Test backups and updates
before relying on it.

**Which languages are supported?**
English, German, Polish, Catalan, Dutch, Italian, Spanish and French. English and
German are maintained. The other languages show English texts where a translation
is missing. The texts are in the repository
[Runalyze_translations](https://github.com/lowtower/Runalyze_translations).

**How do I move from v4.3 to this version?**
Follow [Upgrade from v4.3](Upgrade-from-v4.3.md). Version 5.0 needs PHP 8.5.

**Can I run it with Docker?**
Docker is only meant for [development](Development.md). For an installation that
you rely on, use a [LAMP server](Installation.md).

## Login

**My authenticator code is rejected. What can I do?**
Check that the time on your phone is set automatically, and wait for the next
code: each code works only once. You can also use a recovery code.

**I have lost my phone.**
Log in with a recovery code and disable two-factor authentication. Without
recovery codes, only the operator can disable it. See
[Two-factor authentication](Two-Factor-Authentication.md#new-phone).

## Imports

**Why does my upload script get HTTP 401?**
With two-factor authentication, the API no longer accepts your password.
Use an [API token](Two-Factor-Authentication.md#api-tokens). After several
wrong attempts, correct credentials are also rejected for a short time.

**Why does the import of FIT or TTBIN files fail with a message about a program?**

- For FIT, check that the web server user can run the [Go decoder](../lamp-installation.md#install) at `FIT_DECODER_PATH`. To use the Perl reader, set `FIT_DECODER_PATH=` in `.env.local` and check `PERL_PATH` (default `/usr/bin/perl`).
- For TTBIN, build [ttbincnv](../lamp-installation.md#tomtom-files) and check `TTBIN_PATH`.

**Why is my activity type not detected?**
Your sport needs an activity type with the shortcut IT, RG, TR, GA or PG, see
[Devices](Devices.md#detection-of-activity-types). To use the name of a FIT
workout, the activity type needs exactly the same name as on the watch.

**Why are no route names/peaks added to my activities?**
Route enrichment runs during bulk import only and requires `OSM_OVERPASS_URL`
to be configured (see [Configuration](Configuration.md)). For an existing
activity, use the button "Find route name" in the edit form.

**Why is no weather data imported?**
Weather is only loaded for sports that take place outside. Check the API keys and
proxy settings in [Configuration](Configuration.md).

**Why was no equipment assigned during bulk import?**
The category needs single choice, the sport must be set for the piece of equipment
itself, and the date of the activity must be within its period of use. If several
pieces of a category match, none is assigned and the command shows a warning.

## Activities and evaluation

**Why does my heart-rate search behave oddly with Performance Condition?**
The search page still uses values based on 100; search for "+5" as "105".

## Backup

See [Backup and restore](Backup-and-Restore.md) for a full system backup.

**Does the account backup include the sports assigned to equipment?**
Yes. Both relations, equipment types to sports and equipment to sports, are
exported and imported.

## Database

**Where do I find migration commands and repair SQL?**
See [Database](Database.md).

## Licensing

**May I redistribute or host this fork publicly?**
The permission for the complete application remains unresolved. The AGPL grant
covers independent work by lowtower. See [Licensing](Licensing.md).

See [Troubleshooting](Troubleshooting.md) for common installation and runtime errors.
