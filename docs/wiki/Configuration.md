# Configuration

Application configuration lives in `config.yml` (and the Symfony configuration
under `config/`). This page lists the fork-specific settings.

## Weather

| Key | Purpose |
| --- | --- |
| `meteostatnet_api_key` | Enables historical weather data via [MeteostatNet](https://meteostat.net) for activity editing and bulk import |
| `weather_proxy` | HTTP proxy for OpenWeatherMap and MeteostatNet requests |

Weather loading during bulk import only runs for outdoor activities.

## OpenStreetMap (route enrichment)

| Key | Purpose |
| --- | --- |
| `osm_overpass_url` | Overpass API endpoint used to determine route names, places, peaks, waters and hiking ways during bulk import. No determination happens without a configured URL. A good public endpoint (without limits) is `https://overpass.kumi.systems/api/interpreter` or `https://overpass-api.de/api/interpreter`; a local instance also works. |
| `osm_overpass_proxy` | Proxy server for Overpass requests (for example Tor, to hide your IP). |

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
