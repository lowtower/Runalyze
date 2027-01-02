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

The Leaflet route and layer extensions live in `assets/modules/` and load with
the map runtime. Inclusion in the Vite module graph establishes reachability,
not whether every handler or export runs. Check direct visits, AJAX fragments,
plugins and shared pages before removing a consumer. The files under
`public/build/` are generated copies. The lockfile pins browser packages.
The build configuration, Playwright and shell tests run separately.

| Source | Dependencies and consumers |
| --- | --- |
| `assets/runtime-base.js` | Initializes the native runtime and request tracker. The jQuery import, runtime aliases and package have been removed. Tablesorter has been removed. The page request indicator uses a native progress element. Navigation uses native details menus and a native dialog. Bootstrap JavaScript and Popper have been removed. The shared tooltip enhancement uses browser events and daisyUI theme colors. |
| `assets/runtime-full.js` | Registers the feature and chart lifecycles directly and bootstraps marked pages after the document is ready. The legacy adapter directory and global Feature adapter are gone. |
| `assets/modules/feature.mjs` | The activity and backup upload handlers import Uppy and XHR Upload when a user selects a file. Form controls import Tom Select when a matching select exists. Native DOM events handle select-all/none, activity type filters, date ranges, row ordering, checkbox visibility, and import row selection. Search pagination submits the existing form through the browser. Race times use native integer arithmetic. |
| `assets/runtime/maps.js` | Leaflet and the route and layer extensions. The map loader imports the module when a declarative map approaches the viewport. |
| `templates/notifications.html.twig` | Native time elements show the account-localized timestamp. Notification polling uses the Page Visibility API; the list no longer needs a date-formatting library. |
| `assets/modules/application-lifecycle.mjs` | Registers the dashboard, forms, editor, notifications, settings and charts. Sport zone controls and settings fieldsets use native DOM events; the sport-specific global adapter is removed. Password reveal and registration time zone detection only need browser APIs. |
| `assets/modules/charts/` | Trend analysis imports polynomial regression only after a successful form response. The renderer imports ECharts when a chart approaches the viewport. The two plot views share D3 array, axis, scale, color, selection and shape modules. |

The map loader creates the map runtime only after a map appears. Route and
layer factories receive Leaflet and their dependencies as arguments. The
fullscreen button uses native events. Chart controls resolve the injected map runtime
during interaction, including when a chart loads before the map. The map code
does not require jQuery or publish `window.L` or `window.RunalyzeLeaflet`.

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


## Bundle 4: dependency review

The production build on develop `b59e4df` (after #950) uses Node 22.23.5,
gzip 6 and Brotli 5. All sizes are bytes.

| Chunk | Raw | gzip | Brotli | When requested |
| --- | ---: | ---: | ---: | --- |
| runtime-full (before) | 451778 | 140316 | 133250 | Full application |
| runtime-full (after) | 319950 | 103245 | 98578 | Full application |
| trend | 58780 | 14325 | 13705 | After a successful trend analysis response |
| renderer | 632899 | 209321 | 196793 | A declarative chart is present |
| d3-plot | 75344 | 25202 | 23698 | Race performance or climb score plot |

The initial runtime is 131828 bytes smaller (29.2%) than after #950 and
394283 bytes smaller (55.2%) than the baseline after #943. Registration
remains 1101 bytes. These are build sizes, not network timings.

| Dependency | Decision |
| --- | --- |
| Luxon | Remove. Race performance used only duration formatting; the test suite used only the current UTC date. Preserve the thresholds, rounding and truncated hundredths with native arithmetic and use an ISO date in the test. |
| ifvisible.js | Remove. Notification polling was its only application consumer. Pause the minute timer while the document is hidden and check on return, subject to the existing request and 30-second guards. A visible but idle page can now receive notifications. The old 30-second inactivity timer could stop the 60-second poll before it ran. |
| Pace | Keep for now. It reflects initial document loading and AJAX requests, including explicit activity-navigation restarts. Existing fragment loading states cover individual targets, but removing the global bar changes user feedback. Review that bar with the navigation and component work in #706 (Part 5). |
| D3 | Keep the six modular imports. Race performance uses logarithmic scales, SVG axes, interactive points and annotations. Climb score uses scales, curves, color and pointer interaction. Native SVG can draw these plots, but a rewrite would duplicate the scales, interpolation and interaction logic. The shared D3 chunk and both views already load on demand. |
| ECharts | Keep. The declarative chart renderer uses canvas charts, axes, legends, tooltips, zoom and linked activity interactions. There is no equivalent native chart API. Revisit the chart module set only with measured usage and equivalent interaction and accessibility tests. |
| Polynomial regression | Keep the fourth-degree normalized fit and the existing sample count and quantiles. The controller returns timestamped measurements. Moving the fit to the server would change that response and introduce numerical work in PHP; do not replace the tested numerical library just to reduce dependency count. Split the chart options from the calculation and defer the calculation to a separate chunk imported after the trend request succeeds. ANOVA and other charts do not import the numerical library. |

The tests check the minute timer during visibility changes and after
cleanup, including a queued callback while hidden. Trend tests check
actual script requests, replacement of a form during the import, and
a failed module request. The chart specification tests still check the
same polynomial fit. The production lockfile and license inventory no
longer contain Luxon or ifvisible.js. The stylesheet and supplementary
license notices are unchanged.

### Integration after #949

The merged statistics and theme changes in develop `22641554` modify the
initial runtime. Rebuilding the combined sources gives 319056 bytes
(gzip 102973, Brotli 98332), compared with 450884 bytes (gzip 140043,
Brotli 133024) on that develop revision. The reduction from Bundle 4
remains 131828 bytes (29.2%). No statistics or theme changes are added
to this pull request.


## Bundle 5: components and loading feedback

Production build on develop `d24a4af` (after #951), Node 22.23.5,
gzip 6 and Brotli 5. All sizes are bytes.

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 319056 | 102973 | 98332 |
| runtime-full (after) | 306526 | 99097 | 94619 |

The initial runtime is 12530 bytes smaller (3.9%). Registration remains
1101 bytes. Pace, its global adapter, manual restart attributes and the
legacy progress styles are removed, together with the npm package and
its browser license entry.

The existing Twig progress component now supports an indeterminate
state. The page indicator shows after 150 ms for an unfinished
same-origin jQuery AJAX request. It stays visible until the last tracked
request finishes, including errors and cancellations. Notification
requests, the debug toolbar and other origins do not trigger it. It is
hidden on pages without JavaScript and is not included in AJAX
fragments or account pages without the application runtime. It does not
intercept network APIs or simulate a percentage. Browsers provide their
own full-document navigation feedback. The existing per-feature
loading and error states (including native fetch, charts and uploads)
remain in place.

### Component review with #706

| Area | Remaining consumers and next step |
| --- | --- |
| Sorting and pagination | Tablesorter has been removed. Bundle 6 deferred the enhancement. Bundle 8 moves body value sorting and pagination to the account-scoped repository and removes the unused client-side pager. Bundle 9 moves equipment statistics sorting to PHP and removes two unused parsers. Bundle 10 moves race result sorting to PHP and removes the date and temperature parsers. Bundle 11 moves lap sorting to PHP and removes the remaining dependency, adapters, legacy jQuery compatibility shim and license notice. |
| Navigation | The sidebar uses native details groups and Bundle 7 replaces its Bootstrap Offcanvas with a native modal dialog on small screens. Bundle 12 migrates Twig Menu and the dataset menu to native details and summary with keyboard, focus and positioning tests. |
| Dialogs | The overlay adapter and jQuery loadDiv plugin were removed in #1017. The multi-editor uses the shared Fetch loader. Activity deletion uses native confirmation. |
| Forms | Symfony renders fields, constraints and submission targets; the editor and select enhancements load only when needed. Keep native controls and actual form posts. The upload and chart forms have local loading and error feedback. |
| Dashboard | Statistics navigation and filters from #949 already render links and forms that can work without JavaScript. Partial reloads use the shared Fetch loader. Some display effects still use jQuery. |

These are separate migrations, not prerequisites for changing the
global loading indicator. The design and component work in #706
continues in parallel; coordinate before retiring a remaining
dependency in Part 6.

## Bundle 6: load sortable tables on demand

Production build on develop `b7f84847` (after #953 and #954), using
Node 22.23.5, gzip 6 and Brotli 5. All sizes are bytes.

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 306517 | 99083 | 94603 |
| runtime-full (after) | 239516 | 77878 | 74368 |
| table-sorting (on demand) | 67567 | 21717 | 21076 |

The initial runtime is 67001 bytes smaller (21.9%). The table-sorting
chunk includes Tablesorter, its pager, the jQuery 4 compatibility
functions and the existing parser and lifecycle code. It is requested
only when the application finds a sortable table or an existing selector
or pager marker. The sport form is still initialized synchronously. A
fragment replaced during loading is not initialized; the module scans
the current document after loading and on subsequent refreshes. The
pager is hidden until its table is enhanced. Without JavaScript, or if
the module cannot be fetched, all server-rendered rows remain readable.
The numeric parsers, initial order, keyboard sorting and page-size
controls retain their existing behavior. The compatibility functions
are not added to jQuery on pages without sortable tables.

Pages that use sorting request 307083 bytes in total, 566 bytes more
than the previous initial runtime. This is a build-size comparison,
not a network timing measurement. Registration remains 1101 bytes.
No dependency versions or license notices change. Replacing the
remaining sortable table consumers with native or server-side controls
is separate work; do not remove their functionality while the design
changes in #706 are still being integrated.


## Bundle 7: native mobile navigation

Production build on develop `4c5bd4e` (after #956), using Node 22.23.5,
gzip 6 and Brotli 5. All sizes are bytes.

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 239516 | 77878 | 74368 |
| runtime-full (after) | 231344 | 76065 | 72641 |

The initial runtime is 8172 bytes smaller (3.4%). The mobile navigation
uses `dialog.showModal()` instead of Bootstrap Offcanvas. The same
sidebar is moved into the dialog on a small screen and restored to its
original position on close or desktop resize. No duplicate navigation
markup is needed. The browser manages modality, inert background and
Escape; the close button receives initial focus, focus is returned to
the opener, and the menu closes when a link or the backdrop is selected.
The current page, link targets and desktop details groups are unchanged.
Without JavaScript, ordinary links in the mobile bar and sidebar use
same-document fragments on the current request URI, with a CSS target
fallback. There is no modal focus trap in the no-script fallback.

The obsolete Offcanvas import, dismiss attributes and backdrop styles
are removed. Bootstrap Dropdown, Tooltip and Popper remain for their
other consumers. No package or license changes. Registration stays
1101 bytes. These are build sizes, not network timings.

### Integration after #955

Rebuilding after the parallel prognosis, calculation and chart changes
in develop `bd1973e0` gives 230982 bytes (gzip 75959, Brotli 72553),
compared with 239154 bytes on that develop revision. The reduction from
Bundle 7 remains 8172 bytes. The design and translation changes in #955
are preserved.

## Bundle 8: server-side body value sorting

The body values list uses a GET form for its sort field, order and page size.
The repository selects only the current account's requested page, orders by
stored numeric values or notes, and uses the timestamp and ID to resolve ties.
Page links work without JavaScript and keep the selected sort and page size.
The former Tablesorter pager, unused Twig component and macro are removed.
Other Tablesorter consumers retain deferred sorting without the pager plugin.

Production build on develop `4c2cc230` (after #958), using Node 22.23.5:

| Chunk | Before (bytes) | After (bytes) |
| --- | ---: | ---: |
| runtime-full | 230271 | 230235 |
| table-sorting (on demand) | 67567 | 46726 |

The deferred sorting chunk is 20841 bytes smaller (30.8%).
The body values list no longer requests that chunk. The remaining
Tablesorter consumers still use it. No package versions or license
notices change. These measurements are build sizes, not network timings.

Integration with develop `497527fc` (after #959) preserves the calendar and
activity-list redesign. The initial runtime changes from 229486 to 229450
bytes and the deferred sorting chunk remains 46726 bytes instead of 67567.

## Bundle 9: server-side equipment statistics sorting

The equipment statistics table uses native GET controls for all ten sortable
columns. The repository still returns the current account's used equipment
only. PHP sorts the existing statistics rows, retaining the default order
(active before inactive) until a sort is selected and keeping equal rows in
their original order. Missing numeric values are last in both directions.
Pace and speed are compared in the selected sport's unit, before rounding.
No new database query or JavaScript is needed.

Production build on develop `43dcad32` (after #965), using Node 22.23.5:

| Chunk | Before (bytes) | After (bytes) |
| --- | ---: | ---: |
| runtime-full | 229450 | 229450 |
| table-sorting (on demand) | 46726 | 46642 |

The equipment statistics page no longer requests the deferred sorting chunk.
The English-distance and activity-count parsers have no remaining consumers
and are removed. Race results and laps still use deferred Tablesorter.
No dependency or license notice changes.


## Bundle 10: server-side race statistics sorting

Personal bests and all race results use native GET controls for every
sortable column. The sort uses raw values from the account-scoped result
query, age grade calculation and selected pace unit. The weather column
sorts by temperature, and the heart rate column by average heart rate.
Missing numeric values stay last and equal rows retain their original
order. The default order, sport and mode filters, fun race actions,
personal best selection, year comparison and trends are preserved.
The date and temperature parsers are removed because only lap tables
still use Tablesorter.

Production build on develop `5a0daad1` (after #968), using Node 22.23.5:

| Chunk | Before (bytes) | After (bytes) |
| --- | ---: | ---: |
| runtime-full | 229450 | 229450 |
| table-sorting (on demand) | 46642 | 46433 |

Race result pages no longer request the deferred sorting chunk.
No dependency or license notice changes.

Integration after #967 (develop `6585f053`) preserves the LESS-to-CSS
migration. With Node 22.23.5 and the new lockfile, the initial runtime
remains 229181 bytes and the deferred sorting chunk decreases from 46642
to 46433 bytes. The local CI dependency and clean frontend checks pass.
The internal comparison value is named separately from the removed
legacy sorter metadata keys.


## Bundle 11: server-side lap sorting and Tablesorter removal

The lap analysis uses a separate native POST form for sorting. The
form retains the applied calculation inputs (including absent distance,
manual time or distance intervals, goals and the manual-lap override),
rather than submitting unsaved changes in the calculation form. It
preserves the inactive-lap checkbox state. Both manually recorded and
calculated laps keep their original numbers; the default order is
chronological, and the explicit number sort groups active and inactive
laps as before. Sorting uses numeric distances, durations, pace or speed,
signed differences, heart rates and FIT measurements or workout values.
Missing values are last and equal rows retain their original order.
The elevation column remains unsorted because it displays two values.

This is the final application consumer of Tablesorter. The package,
deferred adapter, legacy parser and jQuery compatibility shim, styles,
and supplemental notice are removed. Options and Sport keep their
existing lifecycle. The CI dependency checks now require the retired
package and its assets to be absent.

Production build on develop `671d3b13` (after #969), Node 22.23.5:

| Chunk | Before (bytes) | After (bytes) |
| --- | ---: | ---: |
| runtime-full | 229181 | 228824 |
| table-sorting (on demand) | 46433 | 0 |

Lap sorting no longer downloads any table-sorting JavaScript; the full
application runtime is 357 bytes smaller. The aggregate raw JavaScript
saving for the former lap sorting path is 46790 bytes. The browser
license inventory and lockfile remove the retired library. No new
dependencies or translation catalog changes.

Integration after #878 (develop `2ba9d9fd`) preserves the Eddington
statistics, sport season settings and updated translations. The initial
runtime is 228897 bytes versus 229254 on this develop revision, and the
46433-byte deferred chunk is still absent. The combined source and
dependency notices are rebuilt from the merged versions.


## Bundle 12: native application menus

Production build compared with develop `df36d191` (after #971), Node
22.23.5, gzip 6 and Brotli 5. All sizes are bytes.

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 228897 | 75310 | 71938 |
| runtime-full (after) | 224088 | 73920 | 71101 |

The header, mobile add menu, activity toolbar, panel menus and dataset
row menus use native details and summary elements. Links remain usable
without JavaScript. A shared enhancement closes a menu on its selection,
outside click, focus leaving or Escape, restores the trigger focus when
appropriate, and positions the menu within the viewport outside scrolling
cells. The mobile add menu opens above the bottom navigation. It does not
require the Popover API, which is not supported by Safari 16.4.

The initial runtime is 4809 raw bytes smaller. The Bootstrap Dropdown
import, former dropdown data attributes, item classes and event adapter
are removed. Bootstrap and Popper remain installed because Tooltip still
uses them. No dependency or license inventory changes.

Integration after #972 (develop `5a80371f`) preserves the Eddington
chart and zebra color changes. The combined build has a 224153-byte
initial runtime (gzip 73947, Brotli 71131) versus 228962 (gzip 75338,
Brotli 71964) on that develop revision. The raw reduction remains
4809 bytes. No dependency changes.

The browser CI exposed three tests using the old button selector, a
search test with an ambiguous summary selector, and a panel test checking
the order before the asynchronous response had been applied. The native
menu enhancement retains ArrowUp and ArrowDown navigation in addition
to Tab, Enter and Escape. Tests select the relevant summary and wait for
the resulting panel order before checking focus. The corrected build has
224677 raw bytes (gzip 74121, Brotli 71287), 4285 raw bytes below develop
after #972.


## Bundle 13: application tooltips

The application marks enhanced titles with `data-runalyze-tooltip` rather
than the nonstandard `rel="tooltip"`. Native titles remain available when
JavaScript is disabled. A shared tooltip uses hover, keyboard focus and
click for touch devices, dismisses on outside pointer-down, preserves existing accessible descriptions and
does not intercept link or button actions. It uses daisyUI theme colors
and browser geometry to stay visible outside scrolling table cells.
CSS-only daisyUI tooltips cannot escape those containers; the shared
element avoids one instance per cell. Escape dismisses the tooltip before
the enclosing legacy overlay. The existing formatted title allowlist
(em, strong, b, i and br without attributes) is unchanged. All other
markup is escaped. Leaflet and chart-specific tooltips are unchanged.

Bootstrap Tooltip was the final Bootstrap JavaScript consumer. Both
Bootstrap and Popper are removed from the npm manifest, lockfile,
compiled runtime and generated license inventory. CI checks their absence.
jQuery and legacy navigation are separate work.

Production runtime on develop `5a7d3420` (after #973), Node 22.23.5,
gzip 6 and Brotli 5, in bytes:

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 225003 | 74228 | 71370 |
| runtime-full (after) | 180288 | 59299 | 57390 |

The initial runtime is 44715 raw bytes smaller. No new dependencies.

## Bundle 14: sport settings and collapsible form sections

The sport editor uses native DOM events and an HTML template for heart rate and
pace zone rows. Template fields remain inert and are not submitted with the
form, even without JavaScript. Adding, copying and removing rows keeps the
Symfony field names, IDs, labels and current values. Distance selection updates
speed visibility using the native checkbox state. Replaced fragments are
initialized once. The legacy Sport global and jQuery adapter are no longer
needed. The shared fieldset control uses one delegated native click handler
and retains the existing preference service and keyboard behavior.

Compared with develop `3260f3d6` using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 180288 | 59299 | 57390 |
| runtime-full (after) | 180232 | 59290 | 57403 |

jQuery remains in the runtime for other consumers. This change replaces two
component-level uses without changing the package or license inventory.


## Bundle 15: declarative form controls

Multi-import selection defaults are rendered with the existing activity
preview data. New activities are checked and possible duplicates are unchecked
even without JavaScript. Checking a table cell uses the native checkbox click,
including its input and change events. Nested tables and interactive controls
do not toggle the enclosing row.

The shared form controls use native delegated click and change listeners.
Select-all and select-none synchronize Tom Select and emit a browser change
event. Disabled options stay unselected. Activity type filtering, date ranges,
ordering and visibility preserve the existing form values and keyboard behavior.
Overlay search pagination calls the native form submission method, so the
existing fragment submit handler still receives the request. The jQuery
submission and navigation bridge remains separate work.

Compared with develop `06c96475` using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 180232 | 59290 | 57403 |
| runtime-full (after) | 179898 | 59291 | 57350 |

No package or license changes. jQuery remains for other consumers.

## Bundle 16: notifications

Notification polling and read actions use Fetch and native DOM events. The
polling URL is generated by Symfony, including installations in a subdirectory.
Read requests retain the CSRF token and use keepalive so navigation can finish
after the request starts. The unread state changes only after a successful
JSON response. Shared login redirect validation applies to both Fetch and the
remaining jQuery requests. The existing overlay loader is used for overlay
links; native page links retain their navigation behavior.

The visible-document polling timer, overlap guards, late-message detection,
desktop permission controls and read synchronization between the menu and the
full list remain. One delegated click handler handles replaced list fragments.
The notification-specific global adapter is no longer needed. The menu badge
is rendered through an explicit component property so it remains visible when
the details menu is closed.

Compared with develop `f63e767b` using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 179898 | 59291 | 57350 |
| runtime-full (after) | 179360 | 59367 | 57399 |

No package or license changes. Other jQuery consumers remain.

## Bundle 17: activity links and data browser

The activity link, toolbar and data browser menu handlers use delegated native
click events. Replaced rows work without rebinding handlers. Modified clicks
and standalone activity links keep the browser's normal navigation. Dashboard
activity selection retains the existing statistics fragment loader, selected
row highlighting and scrolling on small screens. Smooth scrolling respects
the reduced-motion preference.

The data browser uses the native reload link and URLSearchParams for its
current time range. Privacy and deletion requests retain the existing token,
confirmation, overlay and POST transport in the compatibility adapter.
The search result actions and shared AJAX transport remain separate work.

Compared with develop `c0625859` using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 179360 | 59367 | 57399 |
| runtime-full (after) | 179525 | 59519 | 57498 |

No package or license changes.

## Bundle 18: search result actions and fragment forms

Search result privacy and deletion controls use a delegated native click
handler. The search form is submitted through requestSubmit, so page and
overlay searches use their existing submission paths with current filters.
Updated results work without another initialization hook.

One delegated native submit handler confirms normal forms and handles legacy
fragment forms only inside the existing overlay or multi-editor container.
FormData supplies the string fields in browser order, including repeated
names and selected options. File uploads keep their separate transport. The
existing URL-encoded array contract, including CRLF line endings and the
submit marker, is preserved for the fragment loader. Read the form ID
attribute directly so a field named id cannot change the fragment target. Existing target
selection, reload behavior and visual completion feedback remain.

Compared with develop `77385509` using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 179525 | 59519 | 57498 |
| runtime-full (after) | 179749 | 59586 | 57552 |

No package or license changes. The shared fragment transport and its
completion effects remain compatibility work.

## Bundle 19: fragment navigation and activity section tabs

One delegated native click handler handles the remaining fragment links and
CSRF-protected POST buttons. Replaced links and buttons work without rebinding;
modified clicks retain normal browser behavior. The native target lookup accepts
both current data-target and legacy target attributes. The existing fragment
loader still handles requests and completion.

Activity section navigation has explicit group and panel attributes with
native fragment links, accessible current selection and initial hidden states
rendered by Twig. Javascript changes only the relevant panel visibility,
including the All option. Chart sizing is handled by the existing
ResizeObserver. The old jQuery animation and unused generic toggle adapter
are removed.

Compared with develop `6487f9f8` using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 179749 | 59586 | 57552 |
| runtime-full (after) | 179377 | 59479 | 57448 |

No package or license changes.

## Direct module imports and the activity editor

The base runtime reads page options from the document once. Consumers import
the options from the module. Map and fieldset preferences use the configuration
factory with the shared-view check. None of these needs a global adapter.

The editor loads when an activity form appears. If navigation replaces the form
during the import, only the current form is initialized. The editor and race
performance plot share the formatter and common helpers. The first of those
features to load requests one additional file. Other pages avoid that download.

Compared with develop `1c4d962` using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 177651 | 58704 | 56658 |
| runtime-full (after editor changes) | 175757 | 58025 | 56099 |
| runtime-full (after dashboard changes) | 174517 | 57788 | 55935 |
| formatter (on demand) | 1738 | 775 | 713 |

The dashboard connects the calendar, panels, statistics and activity actions
once per page. They no longer appear on `window.Runalyze`. The statistics
module owns the current activity selection and restores the highlight when
a fragment replaces the calendar. Search results use the same activity
actions as the dashboard.

## Dynamic import failures

The activity form prepares multi-editor navigation and continuation before loading its optional editor module. If the editor module fails, the current and subsequent forms show a warning; native fields and form submission remain available. Tom Select still falls back to native selects. Maps and charts display localized errors and clear their loading state, including charts inserted after a renderer failure. Analysis, race performance, climb score and upload failures keep their existing local feedback. A new document load can request the modules again; automatic reloads or cache-busting retries risk losing unsaved input or mixing incompatible assets after deployment.

## Native bootstrap and direct feature registration

The base runtime creates the shared core and initializes page options. The full
entry registers the feature load hook directly and starts marked pages after
the document is ready. The Feature global and the last two files in the legacy
adapter directory are removed. Climb and race chart lifecycle registration
no longer requires jQuery. jQuery remains for fragment reveal effects and the
legacy AJAX request progress and login redirect bridges; package removal is
deferred until those consumers and their tests have been migrated.

Compared with develop `1a846c6e` using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 175079 | 57950 | 56081 |
| runtime-full (after) | 175048 | 58390 | 56120 |

## Native fragment visibility and request progress

Fragment replacement and dashboard reload remove the loading class to show
the new content immediately. No additional fade or display mutation is needed.
The spinner and request indicator still show pending work. The native request
helper owns the foreground progress counter, including response body reading,
failure and cancellation. The same-origin login redirect validator remains in
use by the request helper and notifications. No jQuery AJAX event bridge
is needed. Browser fixtures exercise real native fragment requests in
parallel with JSON requests; notification polling remains excluded.

There are no remaining jQuery consumers in the application modules. The
runtime import, package, notice and DOM helper use in browser test fixtures
remain until the separate package removal.

Compared with develop `789130b4` using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 175048 | 58390 | 56120 |
| runtime-full (after) | 174561 | 58239 | 55971 |

## Remove jQuery from the runtime and tests

The production runtime no longer imports or publishes jQuery. The remaining
browser fixtures use native selectors, DOM events, properties and node
operations. Shared fixture helpers only construct and mutate test DOM nodes.
The original feature assertions remain, and the fixtures now check that both
former globals are absent. Remove the dependency from the manifest and lock,
rebuild the license inventory, and assert that neither the dependency nor its
license or runtime adapter returns. No other dependency versions change.

Compared with develop `91514f05` using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 174561 | 58239 | 55971 |
| runtime-full (after) | 96032 | 31448 | 29646 |

The initial runtime shrinks by 78,529 bytes (45.0%) raw, 26,791 bytes
(46.0%) gzip and 26,325 bytes (47.0%) Brotli. No initial request is added;
the registration entry and CSS remain byte-identical.

## Explicit application lifecycle

The full entry exports the application as an ES module. It no longer assigns
`window.Runalyze`. The base entry initializes page options, navigation and
request progress. Marked pages expose `data-runalyze-ready` after startup.
The fragment loader refreshes controls before executing response commands.
The application calls each initializer directly, without a hook registry or
a document event. Charts receive a getter so they can use a map loaded later.

Compared with develop `ec88d1e3` using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 96032 | 31448 | 29646 |
| runtime-full (after) | 95153 | 30914 | 29471 |

The initial runtime still requires one script request. The registration
entry and CSS remain byte-identical.

## Native notification timestamps

Only the full notification list used the relative-time custom element, but the
package was included in the initial runtime of every authenticated page.
Render an HTML time element with a machine-readable timestamp and the existing
localized date formatter in the account's timezone. The displayed value is
the exact localized date and time instead of a continuously updated relative
label. It is readable without JavaScript and wraps within the notification row.
The two now-unused runtime entry adapters, npm package and license entry are
removed. The notification polling and read actions remain unchanged.

Compared with develop `b1881705` (including the explicit application lifecycle)
using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 95153 | 30914 | 29471 |
| runtime-full (after) | 71270 | 23777 | 22597 |

The initial runtime shrinks by 23,883 bytes (25.1%) raw, 7,137 gzip and
6,874 Brotli. No initial request is added. The stylesheet grows by 30 raw
bytes for the responsive timestamp width.

## Load chart controls and options with ECharts

The authenticated layout and shared activity pages use the full entry.
Notifications and other pages without a chart need no ECharts options,
chart controls or chart registry. Activity plots, shared athlete plots and
statistics panels can introduce a chart on the first page or in a fragment.
The existing observer starts the renderer once when a chart is present.
The renderer then owns chart updates, disposal, theme changes and toolbar
actions. The climb score view still uses the shared value formatter.
Analysis forms can prepare boxplot data without importing renderer options.

Compared with develop `0f004d82` using Node 22.23.5 (gzip 6, Brotli 5):

| Chunk | Raw | gzip | Brotli |
| --- | ---: | ---: | ---: |
| runtime-full (before) | 71270 | 23777 | 22597 |
| runtime-full (after) | 53783 | 17647 | 16908 |
| renderer (before) | 632899 | 209321 | 196791 |
| renderer (after) | 650442 | 215596 | 202589 |

Pages without ECharts save 17,487 raw bytes (6,130 gzip). Pages that use
both chunks pay 56 additional raw bytes (145 gzip). The request count is
unchanged. These are build sizes. Actual transfers depend on caching and
server compression.

The production build checks the following initial JavaScript limits, including
the clean build in CI. It counts each static import once per entry and excludes
dynamic imports. The limits leave a small margin for build variation.

| Entry | Current raw | Raw limit | Current gzip | gzip limit |
| --- | ---: | ---: | ---: | ---: |
| runtime-full | 52368 | 55000 | 17514 | 18500 |
| widget | 4581 | 4800 | 2221 | 2400 |
| registration | 1101 | 1200 | 536 | 600 |

If an entry grows beyond its limit, check the import graph and document the
page impact before changing the limit in `vite.config.mts`.

## Map durations and chart error recovery

Route tooltips use the shared duration formatter so elapsed hours continue
past midnight. Chart import, parsing and rendering failures use the localized
message on the affected chart. A corrected specification restores the original
height and accessible attributes before rendering. Resize and theme updates
continue for the remaining charts.

Compared with develop `15bb8cd7`, the full entry grows by 369 raw bytes
(119 gzip), the renderer by 97 raw bytes and the map chunk shrinks by 23
raw bytes. The number of initial requests and the entry budgets are unchanged.

## Load ECharts and Leaflet near the viewport

Each module loads once, independently, when its first matching element
intersects the viewport or the 300 px margin above or below it. A chart
in a closed tab and a map far down the page can both stay unloaded.
The loader tracks added fragments and attribute changes, and drops removed
targets. Without IntersectionObserver it loads on the first matching element.

After a successful import the existing chart and map lifecycles handle
rendering, resizing and replacement. The threshold applies to the first
download of each module, not to every canvas or tile. A failed import keeps
the existing localized error for current and later elements until reload.

Compared with develop `603fc0c8` using Node 22.23.5 (gzip 6):

| Initial JavaScript | Before, raw | After, raw | Before, gzip | After, gzip |
| --- | ---: | ---: | ---: | ---: |
| Full entry alone | 54152 | 54590 | 17766 | 17916 |
| Only chart hidden | 704691 | 54590 | 233426 | 17916 |
| Only map hidden | 213203 | 54590 | 64248 | 17916 |
| Both far below the viewport | 863742 | 54590 | 279908 | 17916 |

These totals sum built chunks with an empty cache. Chromium and WebKit
request checks cover tab selection, scrolling, replacement during an import,
the preload margin and the fallback. Pages that need both features immediately
still request three scripts. The full entry costs 438 additional raw bytes
(150 gzip). Registration is unchanged.

## Update charts after DOM changes

The viewport loader and the chart lifecycle collect affected elements once
per mutation batch. The chart lifecycle checks their final position and
specification, so moving a section preserves its canvas and removing it
releases the chart. The lifecycle handles removals directly, avoiding a
registry sweep on every mount.

In the two-chart Chromium fixture, 100 repeated writes of the same chart
specification followed by moving and removing its section triggered 102
document-wide chart queries and 102 reads of the second specification on
`f2d94007`. Both counts drop to zero. Reinserting the section renders it again.

With Node 22.23.5 and gzip level 6, the full entry grows by 137 raw bytes
(56 gzip) and the lazy renderer shrinks by 246 raw bytes (23 gzip).
The initial request count and budget limits stay unchanged.

## Embedded activity widgets

The shared controller decides whether the visitor may see the route.
Without one, the iframe renders the overview and links without application
scripts, module preloads or map settings. With a route, the widget entry
reads the localized fullscreen label and layer keys, then uses the existing
viewport loader. Only the application passes a preference writer to Leaflet.

Compared with `92eeb8bf` using Node 22.23.5 and gzip level 6, the following
totals include static dependencies and, for the last row, the map import.
They exclude tiles, stylesheets and site-specific analytics.

| JavaScript | Before, raw | After, raw | Before, gzip | After, gzip |
| --- | ---: | ---: | ---: | ---: |
| Full entry with static imports | 54727 | 52352 | 17972 | 17505 |
| Widget without a route | 54727 | 0 | 17972 | 0 |
| Widget before map approaches viewport | 54727 | 4581 | 17972 | 2221 |
| Widget with map loaded | 213778 | 165409 | 64454 | 49768 |

The full entry now requests two JavaScript files instead of one. Both
entries share the options and loader chunk. Climb unit formatting moves
to the lazy climb renderer so the full entry no longer needs chart
formatters at startup. A widget with a loaded map requests five JavaScript
files instead of two.

## JavaScript loaded on first use

The production build also checks every dynamic entry against a raw and a
gzip limit. Each row assumes the page entry and its static dependencies
are already loaded. The build counts the feature and its static imports
once, excluding those already on the page. It checks maps separately
after both the full entry and the widget. Nested dynamic imports have
their own budgets.

| Feature | Additional raw | Raw limit | Additional gzip | gzip limit |
| --- | ---: | ---: | ---: | ---: |
| activity-form | 13585 | 14500 | 5573 | 5900 |
| climb-score-view | 67609 | 74000 | 22567 | 25000 |
| maps (full entry or widget) | 160828 | 165000 | 47547 | 49000 |
| multi-select | 42846 | 44500 | 15080 | 15700 |
| race-performance-chart-view | 71887 | 75000 | 24311 | 25000 |
| renderer (ECharts) | 653362 | 665000 | 217324 | 222000 |
| trend | 59702 | 62000 | 14843 | 15500 |
| upload | 50146 | 52000 | 16821 | 17500 |

Measured with Node 22.23.5 and gzip level 6. The limits allow approximately
2–10% growth over this build. Add a budget when introducing a dynamic entry.
If an import becomes eager, review the impact on startup before removing
its budget.

The two D3 views live alongside their lifecycle modules in
`assets/modules/charts/`. Their rows each include the shared D3 code.
Adding the rows together would double-count that code on pages that use
both views. The browser tests check that D3 loads once and only on demand.

## Climb score and race performance

The climb detail page computes the score, flat share and climb list in PHP.
The view and the server use the same corrected elevations and omit the two
boundary samples. The profile indices use the last sample at each repeated
distance. The first slope includes the distance from zero in the flat share.
These detail-view conventions differ from processing an entire recorded
activity. Opening the page does not update the stored score or elevations.

The browser receives the climb indices and measurements along with the
track. It draws the profile, formats display units and draws individual
gradients when a native disclosure opens. The score and the shares are
available before JavaScript loads. At the FIETS category boundary, PHP
includes a score of exactly 0.25 in category 5.

The race view measures distance labels after drawing and font loading.
Resizing the container redraws the plot. A single tab stop enters the
results. Left and right move between points, Enter or Space pins a result,
and Escape dismisses it. The year selector highlights matching races.
Best results and candidate distances are computed once per redraw.

Compared with `21c9954e`, the climb view saves 1,207 gzip bytes. Race
performance adds 494 gzip bytes and the full entry adds 9 gzip bytes.
These are JavaScript sizes only. The climb page also sends per-climb data
in its HTML. Both views still share the on-demand D3 modules.
