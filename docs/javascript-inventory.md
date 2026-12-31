# JavaScript inventory

Run the [frontend build](frontend-build.md) to compare changes. The same build runs in CI.
The JavaScript table lists each output chunk once. Start with the entries used by the
page and follow their static imports. Count a shared file once. Follow a dynamic
import only when the page requests that feature.

## Baseline after #943

Production build of `c29e320` with Node 22.23.5. All sizes are bytes.
The report compresses each file separately with Node zlib at gzip level 6 and
Brotli quality 5. Compression can vary between versions. The table excludes CSS,
fonts, HTTP headers and caching. Measure actual transfer and execution in the
browser with a cold cache and record the page, interactions and browser version.

| Chunk | Raw | gzip | Brotli | When requested |
| --- | ---: | ---: | ---: | --- |
| runtime-full | 714233 | 220217 | 209237 | Full pages using the default script block, including sign-in |
| renderer | 632899 | 209320 | 196793 | ECharts chart |
| race-performance-chart-view | 11298 | 3671 | 3500 | Race performance plot |
| climb-score-view | 9101 | 3492 | 3302 | Climb score plot |
| d3-plot | 75344 | 25199 | 23698 | Shared by both plot views |

The three direct dynamic imports in `public/build/entrypoints.json` omit the shared
D3 dependency. Both plots on one page add 95743 raw bytes in total. The renderer
and D3 code reuse the runtime. Do not sum every file to estimate the sign-in cost.

## Sources and dependencies

All 92 JavaScript files under `assets/` and both Runalyze extensions under
`lib/leaflet/` occur in the Vite module graph. This establishes reachability,
not whether every handler or export runs. Check direct visits, AJAX fragments,
plugins and shared pages before removing a consumer. The files under
`public/build/` are generated copies. The lockfile pins browser packages.
The build configuration, Playwright and shell tests run separately.

| Source | Dependencies and consumers |
| --- | --- |
| `assets/runtime-base.js` | Pace for progress, jQuery, compatibility helpers, Tablesorter and its pager. Navigation uses Bootstrap Dropdown and Offcanvas. Tooltips also use Bootstrap. Dropdown and Tooltip use Popper. |
| `assets/legacy/` | Adapters attach modules to `window.Runalyze`. The core sets up login redirects and initializes pages with `data-runalyze-bootstrap`. The activity menu, overlays, settings, dashboard and editor still share this runtime. |
| `assets/modules/feature.mjs` | The activity and backup upload handlers import Uppy and XHR Upload when a user selects a file. Form controls import Tom Select when a matching select exists. The formatter uses Luxon durations. |
| `assets/runtime/maps.js` | Leaflet and the route and layer extensions. A load hook imports the module when a declarative map is present. |
| `assets/runtime-maps-and-vendors.js` | Sport, relative time element and ifvisible.js. Notification polling uses `ifvisible.onEvery`. |
| `assets/modules/application-lifecycle.mjs` | Registers the dashboard, forms, editor, notifications, settings and charts. Password reveal and registration time zone detection only need browser APIs. |
| `assets/modules/charts/` | Chart forms and specifications load polynomial regression eagerly. The renderer imports ECharts. The two plot views share D3 array, axis, scale, color, selection and shape modules. |

Check the consumers of `window.$`, `window.jQuery`, `window.Runalyze`,
`window.L`, `window.Pace` and `window.ifvisible` when splitting entries.
Pace restarts during feature navigation and activity changes. The lazy map module creates the global map object and both extensions before
mounting the current map. Chart controls resolve the current map during interaction.

## Public pages and tests

The default script block in `templates/base.html.twig` includes
`_include/reprise_entry_tags.html.twig`. AJAX responses skip the document head.
A scan of the tracked Twig and application PHP sources found no literal inline
script tags, JavaScript URLs or HTML event handlers. Check rendered pages too,
especially local analytics overrides.

Start with the public account layout. Keep shared athlete and activity pages
separate because they can render charts and maps. Reuse the controller asset
checks in `DefaultControllerTest`, including subdirectory and AJAX requests.
The shell registration fixture checks pointer and keyboard events and unavailable
time zones. The dashboard fixture checks the entry list. Extend the existing
Playwright sign-in and recovery tests with JavaScript disabled.


## Bundle 3: load features on demand

Production build compared with develop `7a35fd9` (after #947) (Node 22.23.5, gzip 6, Brotli 5).
These are per-file sizes, not browser transfer or execution measurements.

| Chunk | Raw | gzip | Brotli | When requested |
| --- | ---: | ---: | ---: | --- |
| runtime-full (before) | 712663 | 219991 | 208880 | Full application |
| runtime-full (after) | 451778 | 140316 | 133250 | Full application |
| maps | 159150 | 46452 | 44411 | A map is present |
| multi-select | 42846 | 15080 | 14664 | An enhanced select is present |
| upload | 49264 | 16325 | 15837 | A file is selected for activity or backup import |
| activity-form | 10393 | 3332 | 3172 | An activity form is present |

The initial runtime is 260885 bytes smaller (36.6%). The four feature chunks
reuse the existing dependencies when necessary. CSS, fonts, charts and map tile
requests are not included. The map and select tests use actual script requests,
including a delayed response while a fragment is replaced; the upload fixture
checks that the upload module is requested only after file selection, at both
the web root and a subdirectory. Native select values and the upload error
message remain available if a feature module fails to load. Maps display the
existing map error message. Uploads require JavaScript.
