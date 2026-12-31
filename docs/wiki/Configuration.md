# Configuration

## Registration and legal documents

Set `USER_CAN_REGISTER=true` to allow public registration after creating an
administrator. Maintain the instance operator's terms and privacy policy under
Administration → Terms of use and Administration → Privacy policy. Both editors
support all eight interface languages, plain text and HTML with basic formatting
and links. The HTML sanitizer removes scripts, styles, embedded media and unsafe
attributes.

The public pages at `/{locale}/terms` and `/{locale}/privacy` choose the requested
language if published, otherwise the instance language, English, or another
published language. The page identifies the language shown when it falls back.
Leaving one language empty does not disable a document in other languages.
Registration requires accepting the terms if any language contains published
terms. If the selected terms change while a registration form is open, the user
must reload and review them. Existing accounts are not asked to accept changes.
The privacy policy is publicly linked, including in the registration form, and
does not have a separate acceptance checkbox. The operator supplies the legal text.

The language catalogs are stored in `data/terms-of-use.json` and
`data/privacy-policy.json`. An existing single-language terms file is assigned
to the instance's default language when the next edit is saved. The LAMP instance
backup includes both files. They are excluded from Git and the image build context.

## Optional services and API keys

You can install RUNALYZE and import local files without provider keys. External requests can disclose coordinates and activity times. Choose providers and review their usage limits before enabling them.

| Service | Application variable | Purpose |
| --- | --- | --- |
| OpenWeatherMap | `OPENWEATHERMAP_API_KEY` | Current weather for recent activities |
| Meteostat | `METEOSTAT_API_KEY` | Historical weather observations |
| Open-Meteo | `OPEN_METEO_ENABLED` | Historical weather without a key, set to `true` to enable; free for non-commercial use only |
| Thunderforest | `THUNDERFOREST_API_KEY` | Map tiles |
| Mapbox | `MAPBOX_API_KEY` | Map access token |
| CARTO | `CARTO_API_KEY` | [Basemaps API key](https://carto.com/basemaps/apikey/) for the Positron map |
| Terrain Tiles | `TERRAIN_TILES_DOWNLOAD` and `TERRAIN_TILES_URL` | Elevation correction without a key, enabled by default. Set `TERRAIN_TILES_DOWNLOAD=false` to disable the download |
| GeoNames | `GEONAMES_USERNAME` | Username for elevation correction where no terrain tile is available |
| OpenStreetMap Overpass | `OSM_OVERPASS_URL` | One or more addresses for route names, peaks, waters and hiking ways during bulk import and in the edit form, separated by commas. `overpass.private.coffee` by default |

These are [application settings](../../config/services.php). A configured variable alone does not establish that a provider still supports the integration. Weather sources are tried in the order OpenWeatherMap, Meteostat, Open-Meteo until one has data. The `GARMIN_API_KEY` entry in [the defaults](../../.env) is currently not used by the application; local FIT import does not need it.

The default interactive maps are OpenStreetMap and OpenStreetMap (de). CARTO, Mapbox and Thunderforest maps require their own operator keys. These map keys are visible to the browser; use restricted public keys and review service terms. Unsupported old layers fall back to OpenStreetMap. See the [provider inventory](https://github.com/lowtower/Runalyze/blob/develop/docs/licensing/data-providers.md) for the applicable service policies and data sources.

Add only the entries you need to the untracked `.env.local` of your installation or development checkout. Replace the empty values with credentials issued by the respective provider. Never commit secrets or share configuration dumps.

```dotenv
OPENWEATHERMAP_API_KEY=
METEOSTAT_API_KEY=
THUNDERFOREST_API_KEY=
MAPBOX_API_KEY=
CARTO_API_KEY=
GEONAMES_USERNAME=
```

In the development setup, restart the worker after changes with `docker compose restart worker`. On a LAMP server, clear the cache with `sudo -u www-data php bin/console cache:clear`.

- Weather is only requested for sports that take place outside.
- Set `WEATHER_PROXY` and `OSM_OVERPASS_PROXY` if outbound requests require a proxy.
- Elevation data comes from the [Terrain Tiles](https://registry.opendata.aws/terrain-tiles/) on AWS. The server downloads a missing tile once and keeps it in `data/terrain-tiles`. A tile covers 1° x 1° and takes 26 MB. The provider sees which tile the server requests, but no route and no user. Stored tiles are also used while the download is disabled, and you can delete them at any time.
- An empty `OSM_OVERPASS_URL` disables the lookup of route names.
- With several addresses in `OSM_OVERPASS_URL`, the next server is requested if a server does not answer, for example `OSM_OVERPASS_URL=https://overpass.private.coffee/api/interpreter,https://overpass-api.de/api/interpreter`. Every server that is requested sees the simplified track of the activity. Check the [usage policy of each server](https://wiki.openstreetmap.org/wiki/Overpass_API) first: the operators of `overpass-api.de` discourage its use in apps. Servers for a single region find no names outside of it.
- After a server error or a failed connection, a service is not requested for 60 seconds. Activities that are imported in the meantime get no weather or route name.

## Programs

| Variable | Default | Purpose |
| --- | --- | --- |
| `FIT_DECODER_PATH` | `/usr/local/bin/fit-decoder` | Reads FIT files. An empty path uses the default executable |
| `TTBIN_PATH` | `/usr/local/bin/ttbincnv` | Converts `*.ttbin` files of TomTom watches |
| `PYTHON3_PATH`, `RSVG_PATH` | `/opt/venv/bin/python3`, `/usr/bin/rsvg-convert` | Create posters |

The development image contains all of them. The [installation guide](../lamp-installation.md) describes how to install them on a server.

## Application secret

`APP_SECRET` signs remember-me cookies and queued messages, and it encrypts the secrets of [two-factor authentication](Two-Factor-Authentication.md#for-operators). Keep it with your backups, but not in the same place. After changing it, codes of authenticator apps no longer work and queued messages are rejected.

## Activity import

- "Import max heart-rate" (configuration > activity form): creates a new
  entry of the body values when the maximal heart rate in imported FIT files
  changes. Disabled by default; bulk import only; main sport only; the highest
  value of a bulk import wins.

Bulk import means `runalyze:activity:bulk-import` and the
[import API](Features.md#imports).

## Sports and training types

- Activity types with these shortcuts are detected in imported files:
  - `IT` — interval training (laps that alternate in time and distance)
  - `RG` — regeneration run (perceived effort = 1, feel = 5)
  - `TR` — tempo run (perceived effort = 10, feel = 1)
  - `GA` — basic endurance (perceived effort = 1, feel = 4)
  - `PG` — Pace Goal (Garmin PacePro plan)
- Otherwise, the name of a FIT workout selects the activity type with the same
  name.
- Each sport can have its own heart rate zones and pace zones. Pace zones can be
  added after a new sport has been saved. Changes also apply to older
  activities. Heart rate zones in a FIT file have priority over those of the
  sport.
- Each sport can have its own first month of the season. Statistics per season
  use it. With January, the season is the calendar year.

## Equipment

- Assign sports to equipment categories **and** to each piece of equipment. The
  sports of a piece of equipment control the automatic assignment during bulk
  import: equipment without a sport is never assigned.
- Only categories with single choice are considered. If several pieces of a
  category match the sport and the date, none of them is assigned.
- Removing a sport from a category does not remove it from its equipment.
- A category can have a maximal distance or duration. You get a notification
  when a piece of equipment reaches it.

## Dataset

- The dataset configuration controls which columns are visible. Fork-specific
  keys include the anaerobic training effect, training effect benefit, lactate
  threshold pace, `with_goal` and "open activity in a new tab".
- The dataset "Settings" entry contains the Tools sub-menu items.
