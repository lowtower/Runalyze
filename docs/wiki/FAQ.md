# FAQ

## General

**Is this fork production-ready for my installation?**
It is a single-maintainer fork, run for personal use, provided as-is and
without warranty. Test backups and updates before relying on it.

**Which languages are supported?**
The base application keeps the upstream translations; new fork features are
German-language only so far.

**What happened to the old Debian/PHP versions?**
The fork moved from PHP 7.2/7.3/7.4 images to a PHP 8.5 / Symfony 8.2 base.
The old `v4.3.0_Debian10_PHP73` tag is no longer maintained.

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

**Why is my training type not auto-detected?**
Auto detection works in batch/bulk import only and requires the training type
shortcuts (IT, RG, TR, GA, PG) configured for your sport. FIT workout-name
mapping requires a training type with the exact (same-language) name as on
the watch. Auto detection and Pace Goal have priority over name mapping.

**Why are no route names/peaks added to my activities?**
Route enrichment runs during bulk import only and requires `OSM_OVERPASS_URL`
to be configured (see [Configuration](Configuration.md)). For an existing
activity, use the button "Find route name" in the edit form.

**Why is no weather data imported?**
Weather loading during bulk import runs for outdoor activities only. Check
the API keys in [Configuration](Configuration.md) and proxy settings.

**Why was no equipment assigned during bulk import?**
Automatic assignment needs: a main equipment type for the sport, single
choice only, a unique or time-ranged equipment for the period, and a sport
assigned on the equipment itself. If multiple equipments match, nothing is
assigned and a warning is logged.

## Activities and evaluation

**Why does my heart-rate search behave oddly with Performance Condition?**
The search page still uses values based on 100; search for "+5" as "105".

**Why does my power value disappear after editing an activity?**
Fixed as of 2023-01-11; update your installation.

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
