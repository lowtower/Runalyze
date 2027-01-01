# External data providers

Reviewed 2026-12-30. These services supply data, not application software.
A data license does not grant unlimited access to a hosted API. The operator
must review the plan, permitted use, attribution, retention, privacy and
redistribution terms for their instance before enabling a service. The links
below are provider documentation, not a legal opinion.

## Interactive maps

The browser requests tiles directly from the selected provider. Requests disclose
tile coordinates, the visitor's IP address and the instance origin to that
provider. The application does not send the GPS polyline to the tile service.
Use an appropriate origin-restricted browser key, not a privileged server token.
The keys are intentionally visible to the browser. No provider key is needed
for the default OpenStreetMap view.

| Layer | Data and service evidence |
| --- | --- |
| OpenStreetMap | [ODbL data and attribution](https://www.openstreetmap.org/copyright); [OSMF tile usage policy](https://operations.osmfoundation.org/policies/tiles/). Use the official HTTPS host, keep attribution visible, allow normal caching and referrers, do not bulk download or prefetch offline tiles. The public server is not a guaranteed service. |
| OpenStreetMap (de) | [German map style](https://openstreetmap.de/germanstyle/), [FOSSGIS tiles](https://tile.openstreetmap.de/), [CC BY-SA 2.0](https://creativecommons.org/licenses/by-sa/2.0/) for rendered tiles. Respect server limits and do not bulk download. |
| Carto | [Basemaps](https://carto.com/basemaps/), [key registration](https://carto.com/basemaps/apikey/), [service terms](https://www.carto.com/legal/basemap-terms/), [attribution](https://carto.com/attribution/). The Positron raster endpoint now requires an API key. Both OSM and CARTO must be credited. Service limits depend on use and plan; bulk extraction and redistribution of tiles are restricted. |
| OpenCycleMap / Thunderforest | [Map Tiles API](https://www.thunderforest.com/docs/map-tiles-api/), [terms](https://www.thunderforest.com/terms/). Both Thunderforest and OSM contributors must be credited. Use the operator's key and check the permitted traffic and caching for the plan. |
| MapboxOutdoor | [Outdoors style](https://docs.mapbox.com/map-styles/reference/outdoors/), [Static Tiles API](https://docs.mapbox.com/api/maps/static-tiles/), [terms](https://www.mapbox.com/legal/tos/), [attribution](https://docs.mapbox.com/help/dive-deeper/attribution/). Use the operator's public scoped token. Mapbox logo and text attribution are required. The local [logo](../../assets/images/mapbox/mapbox-attribution-logo.svg) is the unchanged SVG embedded in the provider's attribution example for this purpose (SHA-256 `5264953cff7019fac1291eb3e2220f8b52f0551ab652a0803484c537ec6eb438`). It is a provider mark, not an AGPL asset or a general license grant. |

The default map layers use HTTPS. Providers with keys are only added when a
key is configured. An existing saved layer that is no longer available falls
back to OpenStreetMap without a database migration. It can be changed in the
map layer selector.

### Retired or unverified integrations

| Former layer | Reason |
| --- | --- |
| OpenStreetMap (hot) | [OSM France usage policy](https://www.openstreetmap.fr/usage/) restricts use to publicly accessible maps without login, among other conditions. A private RUNALYZE activity view does not meet that condition. |
| OpenMapSurfer, Hydda | The historical provider endpoints were removed from the [upstream Leaflet providers project](https://github.com/leaflet-extras/leaflet-providers/blob/master/CHANGELOG.md). No supported replacement for the old URLs was established. |
| HikeBikeMap | [The historical Wikimedia-hosted tile service ended in 2022](https://wiki.openstreetmap.org/wiki/Hike_%26_Bike_Map). |
| HERE | [HERE Raster Tile API migration guide](https://docs.here.com/map-rendering/docs/migration-guide-raster-tile-api). The v2 endpoint and old application-ID/token integration are not migrated to a new contract. |
| GoogleMaps, GoogleTerrain | [Google Maps Platform FAQ](https://developers.google.com/maps/faq) and [Map Tiles API](https://developers.google.com/maps/documentation/tile/get-api-key). The former undocumented tile URLs bypassed the supported authenticated API. |
| SigmaCycle | No current public API documentation or permission for third-party use of the old tile host was established. |
| Esri, EsriSatellite | [Esri's classic raster basemap endpoints are deprecated](https://developers.arcgis.com/esri-leaflet/api-reference/layers/basemap-layer/) and may be withdrawn. A replacement needs the supported account, API and provider attribution. |
| Stamen, StamenWatercolor, StamenTerrain | [The original Stamen tile servers were retired in 2023](https://stamen.com/stamen-x-stadia-the-end-of-the-road-for-stamens-legacy-map-tiles/). Stadia Maps is a separate service with its own access terms. |

The retired layers are no longer in the selector. No replacement service is
enabled or billed automatically. In particular, satellite imagery and the
old Stamen styles require a separate supported integration if needed.

## Weather, elevation and route enrichment

Weather and enrichment requests are sent by the server, not the visitor's
browser. Weather requests include a location and, for historical weather, a
date or time. The weather cache stores the provider source when known.
The activity view and the activity edit form display the corresponding
provider and license links. Credits appear alongside the weather values, including
when cached data is reused; the activity list, search results and public athlete
list mark each activity with a single numbered weather footnote, preferably
next to the weather icon or otherwise beside its first visible weather value.
They display one combined line of source and license credits below the current
table, including all providers contributing to temperature summaries. Unknown provider IDs are not attributed
to an assumed source. Historical records without provider metadata cannot
establish their source. RUNALYZE maps weather conditions to its own codes, converts and
rounds values for display, and allows manual edits. The displayed values may
therefore differ from the original observations.

| Provider | Purpose and evidence |
| --- | --- |
| OpenWeatherMap | Current conditions via `api.openweathermap.org/data/2.5/weather`, operator key. [API guide](https://openweathermap.org/guide), [license FAQ](https://openweathermap.org/faq), [pricing and license conditions](https://openweathermap.org/price). Standard subscriptions use ODbL with attribution; enterprise contracts can differ. Check the specific contract for storage and redistribution of weather data. |
| Meteostat | Historical point observations via `meteostat.p.rapidapi.com/point/hourly`, operator key. [Data license](https://meteostat.net/docs/license) (CC BY 4.0, credit Meteostat and its data sources), [API documentation](https://meteostat.net/docs/api/point/hourly), [terms](https://meteostat.net/docs/terms). The RapidAPI account and API access terms are separate from the data license. |
| Open-Meteo | Historical archive via `archive-api.open-meteo.com`; disabled by default. [Data license](https://open-meteo.com/en/licence) (CC BY 4.0), [hosted API terms](https://open-meteo.com/en/terms). The free public endpoint is for non-commercial use; commercial use requires an appropriate plan or self-hosted service. |
| Dark Sky | Historical stored weather attribution only. No current requests to the retired service. |
| Mapzen Terrain Tiles | Missing elevation tiles from AWS S3 are cached locally. [AWS registry](https://registry.opendata.aws/terrain-tiles/), [source-specific attribution](https://github.com/tilezen/joerd/blob/master/docs/attribution.md). The dataset combines several source licenses. Retain the source-specific credits, including those on the About page. Do not treat all elevation sources as one license or assume unrestricted redistribution. |
| GeoNames | Optional SRTM3 fallback via `secure.geonames.org/srtm3JSON`. [Data and web-service terms](https://www.geonames.org/export/), [credits](https://www.geonames.org/export/credits.html). Use the operator's username and observe the service quota. |
| GeoNames place data | Local index for the titles of imported activities. Only the installation downloads `cities500.zip` from `download.geonames.org`, activities send no coordinates. [CC BY 4.0](https://www.geonames.org/export/), [credits](https://www.geonames.org/export/credits.html). |
| Overpass | Route enrichment through `OSM_OVERPASS_URL`, by default [Private.coffee Overpass](https://overpass.private.coffee/). [OSM data license](https://www.openstreetmap.org/copyright). Several endpoints can be configured as fallbacks. Requests reveal the simplified track; review the usage and privacy policy of every endpoint. An empty URL disables route-name lookup. |

See [configuration](https://github.com/lowtower/Runalyze/wiki/Configuration)
for configuration variables and controls. The application does not require
paid API access to import local activities. The operator remains responsible
for the disclosure of provider requests in the instance's privacy policy and
for the terms of stored or exported data.
