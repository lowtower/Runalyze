# Features

Feature guide for the fork additions, grouped by area. The dated change
history lives in the
[CHANGELOG](https://github.com/lowtower/Runalyze/blob/develop/CHANGELOG.md).

Hawk (codeproducer198) developed most of these features in the preceding fork
[codeproducer198/Runalyze](https://github.com/codeproducer198/Runalyze).

## Imports

- Web upload and bulk import are available.
- Batch/bulk imports can set/override the sport type, auto-assign main
  equipment, auto-detect training types (IT, RG, TR, GA, PG) and map FIT
  workout names to training types.
- The import filename is stored in the activity title.
- REST endpoint `POST /api/import/activity` for programmatic bulk upload:

```sh
curl -u "<username>:<api-token>" -H "Accept-Language: de,en" \
  -X POST https://<domain>/api/import/activity \
  -F 'file1=@afile.fit' -F 'file2=@another.fit' -w 'HttpCode: %{http_code}\n'
```

- Create the token in the account settings, see
  [API tokens](Two-Factor-Authentication.md#api-tokens). The password also
  works as long as two-factor authentication is disabled.
- HTTP 200 when all files are imported, 202 on duplicates or failures, 400 on
  invalid uploads, 401 on wrong credentials, 500 on technical errors; details are returned as `text/plain`.
- Existing activities can be enriched with route information afterwards:

```sh
bin/console runalyze:activity:bulk-routeval --env=prod [--nexted] [--override] username trainingId
```

## Account security

- Optional two-factor authentication with an authenticator app and recovery
  codes, and revocable API tokens for upload scripts (see
  [Two-factor authentication](Two-Factor-Authentication.md)).

## Routes and maps

- Route enrichment via OpenStreetMap Overpass: peaks, saddles, places, huts,
  waters, forests, hiking ways and tourism information are appended to the
  route name, cities and notes during bulk import (see
  [Configuration](Configuration.md)).
- Route network: up to 250 routes per interval, "Position interval" setting to show every n-th GPS
  point (up to 1250 routes total), tooltips with date, name and distance.
- Pause table in the "Miscellaneous" section and pause index in the map
  tooltip.

## Weather

- OpenWeatherMap, MeteostatNet and optionally Open-Meteo (historical data) support, with HTTP proxy
  configuration and per-activity temperature fallback chain (see
  [Configuration](Configuration.md) and [Devices](Devices.md)).

## Data view

- Percent bars in pace and heart rate cells.
- GAP (gradient-adjusted pace) for running, also in combined diagrams.
- 3 decimal places for distances by default (swimming).
- Quick sport filters in the data browser header.
- "Open activity in a new tab" dataset key.

## Equipment

- Sports assignment on equipment level for automatic bulk-import assignment;
  equipment distance/duration accounting fixed on activity deletion; start
  date fix.

## Evaluation

- Average heart rate for active rounds (`pulse_avg_active`).
- Borg CR10 scale (1–10) with emoji feedback for self-evaluation feeling.
- Detailed swimming evaluation (see [Devices](Devices.md)).
- Strength training evaluation (see [Devices](Devices.md)).
