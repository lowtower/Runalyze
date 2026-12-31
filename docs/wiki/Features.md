# Features

Feature guide for the fork additions, grouped by area. The dated change
history lives in the
[CHANGELOG](https://github.com/lowtower/Runalyze/blob/develop/CHANGELOG.md).

Hawk (codeproducer198) developed most of these features in the preceding fork
[codeproducer198/Runalyze](https://github.com/codeproducer198/Runalyze).

## Imports

- Files can be uploaded in the browser, sent to an API or imported with the
  command `runalyze:activity:bulk-import`.
- Supported formats are FIT, TCX, GPX, KML, KMZ, PWX, HRM, SLF, SML, TRK,
  FITLOG, TTBIN, Logbook, XML of Polar and Suunto, and CSV of Epson and Wahoo.
  ZIP archives can contain several files.
- The title comes from the file, for example the track name of a GPX file or the
  workout name of a FIT file. Files without a title get
  the place of the start and the sport, for example "Houyet Cycling", or only the
  sport without GPS data. The place comes from a local
  [index](Updating.md#updating-to-the-state-of-2026-12-31-or-later). The name of
  the file is shown in the details of the activity.
- All imports detect activity types (IT, RG, TR, GA, PG) and use the names of FIT
  workouts, see [Devices](Devices.md#detection-of-activity-types).
- Bulk imports with the API or the command also assign equipment and look up
  route names. The command can set the sport for all files.
- REST endpoint `POST /api/import/activity` for programmatic bulk upload.

Replace `alice` and `runalyze.example.org` with your username and host. Enter the API token at the password prompt.

```sh
curl -u alice -H "Accept-Language: de,en" \
  -X POST https://runalyze.example.org/api/import/activity \
  -F 'file1=@afile.fit' -F 'file2=@another.fit' -w 'HttpCode: %{http_code}\n'
```

- Create the token in the account settings, see
  [API tokens](Two-Factor-Authentication.md#api-tokens). The password also
  works as long as two-factor authentication is disabled.
- HTTP 200 when all files are imported, 202 on duplicates or failures, 400 on
  invalid uploads, 401 on wrong credentials, 500 on technical errors; details are returned as `text/plain`.

## Exports

- A single activity can be exported as TCX, GPX, KML or FITLOG file. The files
  contain pauses, notes and the sport, as far as the format has a place for
  them. KML files do not contain them.
- **Tools → Backup** creates a ZIP archive with all activities as TCX or GPX
  files and a table `activities.csv`. TCX files require recorded times, GPX
  files a recorded route. Values without a place in these formats, such as heart
  rate variability, are only in the account backup.

## Account security

- Optional two-factor authentication with an authenticator app and recovery
  codes, and revocable API tokens for upload scripts (see
  [Two-factor authentication](Two-Factor-Authentication.md)).

## Administration

- Administrators can find, suspend and delete accounts, manage administrator
  rights, retry failed background jobs and send notifications to all accounts.

## Routes and maps

- Route enrichment via OpenStreetMap Overpass: peaks, saddles, places, huts,
  waters, forests and hiking ways are added to the route name and notes during
  bulk import (see [Configuration](Configuration.md)). Tourist information is
  only used as the route name if there is nothing else.
- For existing activities, use the button "Find route name" in the edit form, or
  this command. `--nexted` continues with all later activities, `--override`
  replaces existing route names:

```sh
sudo -u www-data php bin/console runalyze:activity:bulk-routeval [--nexted] [--override] username activity-id
```

- Route network: up to 250 routes per interval, "Position interval" setting to show every n-th GPS
  point (up to 1250 routes total), tooltips with date, name and distance.
- Pause table in the "Miscellaneous" section and pause index in the map
  tooltip.

## Weather

- Weather comes from OpenWeatherMap, Meteostat or Open-Meteo, see
  [Configuration](Configuration.md). During bulk imports it replaces the
  temperature that the device has recorded.

## Data view

- Percent bars in pace and heart rate cells.
- GAP (gradient-adjusted pace) for running, also in combined diagrams.
- 3 decimal places for distances in the activity view.
- Quick sport filters in the data browser header.
- "Open activity in a new tab" dataset key.

## Equipment

- Bulk imports assign equipment automatically if the sport is set for the piece
  of equipment, see [Configuration](Configuration.md#equipment).
- A notification appears when a piece of equipment reaches the maximal distance
  or duration of its category.

## Evaluation

- Heart rate zones and pace zones for each sport.
- Average heart rate for active laps.
- Calories of activities without a value from the device are estimated from
  heart rate, duration, gender, age and weight, and marked as estimated.
- Borg CR10 scale (1–10) with emoji feedback for self-evaluation feeling.
- Detailed swimming evaluation (see [Devices](Devices.md)).
- Strength training evaluation (see [Devices](Devices.md)).
