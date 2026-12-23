# Configuration

## Optional services and API keys

You can install RUNALYZE and import local files without provider keys. External requests can disclose coordinates and activity times. Choose providers and review their usage limits before enabling them.

| Service | Application variable | Purpose |
| --- | --- | --- |
| OpenWeatherMap | `OPENWEATHERMAP_API_KEY` | Current weather for recent activities |
| Meteostat | `METEOSTAT_API_KEY` | Historical weather observations |
| Open-Meteo | `OPEN_METEO_ENABLED` | Historical weather without a key, set to `true` to enable; free for non-commercial use only |
| Thunderforest | `THUNDERFOREST_API_KEY` | Map tiles |
| Mapbox | `MAPBOX_API_KEY` | Map access token |
| HERE | `NOKIA_HERE_APPID` and `NOKIA_HERE_TOKEN` | Legacy map credentials |
| GeoNames | `GEONAMES_USERNAME` | Username for elevation correction |
| OpenStreetMap Overpass | `OSM_OVERPASS_URL` | Endpoint for route names, peaks, waters and hiking ways during bulk import |

These are [application settings](../../config/services.php). A configured variable alone does not establish that a provider still supports the integration. Dark Sky is excluded from the weather fallback chain. The `GARMIN_API_KEY` entry in [the defaults](../../.env) is currently not used by the application; local FIT import does not need it. Starting the Garmin worker alone does not establish synchronization.

### Development

Add only the entries you need to the untracked `.env.local` in your checkout. Replace the empty values with credentials issued by the respective provider. Never commit secrets or share configuration dumps.

```dotenv
OPENWEATHERMAP_API_KEY=
METEOSTAT_API_KEY=
THUNDERFOREST_API_KEY=
MAPBOX_API_KEY=
GEONAMES_USERNAME=
```

Restart long-running workers after changes. For weather during bulk import, use an outdoor activity. Check `WEATHER_PROXY` and `OSM_OVERPASS_PROXY` if outbound requests require a proxy. An empty Overpass URL disables route lookup.

### Production

The [production Compose file](../../docker-compose.prod.yaml) does not forward these optional provider settings. Adding them to the private interpolation file alone has no effect. Leave the verified bundle intact. Provider support in production requires a release that explicitly passes the settings to the relevant containers. Registry authentication and mail delivery are separate from these integrations.

## Application secret

`APP_SECRET` signs remember-me cookies and queued messages, and it encrypts the secrets of [two-factor authentication](Two-Factor-Authentication.md#for-operators). Keep it with your backups, but not in the same place. After changing it, codes of authenticator apps no longer work and queued messages are rejected.

## Activity import

- "Import max heart-rate" (configuration > activity form): creates a new
  body-CR entry when an imported maximal heart rate changes. Disabled by
  default; batch import only; main sport only; the highest HR wins for a bulk
  import.

## Sports and training types

- Training types with these shortcuts enable auto detection during batch
  import (based on Garmin self-evaluation or workout names):
  - `IT` — interval training
  - `RG` — regeneration run (perceived effort = 1, feel = 5)
  - `TR` — tempo run (perceived effort = 10, feel = 1)
  - `GA` — basic endurance (perceived effort = 1, feel = 4)
  - `PG` — Pace Goal (Garmin PacePro plan)
- FIT workout names are auto-mapped to training types with the same name
  (same language as your database). Auto detection and Pace Goal have higher
  priority.

## Equipment

- Assign sports to equipment types **and** to single equipments. The
  equipment-level assignment controls the automatic assignment during bulk
  import: an equipment without a sport is never auto-assigned.
- Mark your main equipment type per sport; only main equipment types with
  single choice are considered.
- Removing a sport from an equipment type does not remove it from its
  equipments automatically — clean up manually.

## Dataset

- The dataset configuration controls which columns are visible. Fork-specific
  keys include the anaerobic training effect, training effect benefit, lactate
  threshold pace, `with_goal` and "open activity in a new tab".
- The dataset "Settings" entry contains the Tools sub-menu items; revert with
  `inc/core/Dataset/Keys/Setting.php#INCLUDE_TOOLS = false`.
