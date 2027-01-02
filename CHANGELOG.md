# Changelog

All notable changes of this fork are documented here. Entries are grouped by
date and category (Added / Changed / Fixed / Removed) below the heading of the
release they belong to. Database migrations required by an entry are named
explicitly.

Every fork change made after the upstream base
[RUNALYZE v4.3.0](https://github.com/Runalyze/Runalyze/releases/tag/v4.3.0) is
part of **5.0.0**, the first fork release version. Upstream release history
(RUNALYZE v1.0 – v4.3.0) is kept at the bottom of this file.

The entries up to 2026-06-11 describe the work of Hawk (codeproducer198) in the
preceding fork [codeproducer198/Runalyze](https://github.com/codeproducer198/Runalyze).

## 5.0.0 (Unreleased)

> [!CAUTION]
> **Create a full backup before updating to 5.0.0.** The update contains
> irreversible database migrations, see
> [Back up and restore](https://github.com/lowtower/Runalyze/wiki/Backup-and-Restore).

### 2027-01-02

#### Security

- The poster tool uses Pillow 13.1.0, which fixes
  [CVE-2026-137940](https://github.com/advisories/GHSA-rr9w-vmjp-9cg9).
  **If you use the poster tool, run the commands in
  [Posters](docs/lamp-installation.md#posters) again.**

#### Changed

- The fourth color of the charts is a berry tone instead of purple, which is easier to tell apart from blue, also with red-green color blindness.
- The column "HRV score" shows the number next to the colored marker, which goes from green over yellow to red.
- Errors and delete buttons are red instead of pink in the dark theme.
- Selected climbs and races are marked in blue, and the categories of climbs are larger and easier to read.

#### Fixed

- The VO2max of Garmin devices is the value after the activity, as in Garmin Connect, not the value before it. Activities that are already imported keep their value until they are imported again.
- Arrows of VO2max values that do not count and locked delete buttons are easier to see in the light theme.
- All routes of a day are visible in the week of the overview, in the dark theme, too.
- The weight chart shows the area up to the desired weight in the light theme, too.
- Keyboard focus is clearly visible in both themes.
- Messages of the installation and the update use the colors of the theme.
- The steps to [restore a LAMP server](docs/lamp-installation.md#restore) install
  the cron file of the restored revision. After a rollback of a completed update,
  the newer cron file stayed and its nightly jobs failed.

### 2027-01-01

#### Added

- The best efforts of an activity are stored on import: the best times from 400 m to the marathon and the best distance and measured power from 30 seconds to 2 hours (#877). Pauses count as time. *Calculate missing best efforts* in the database cleanup fills them for existing activities. Migration: `Version20270101150000`.
- The lists of activities have a column "Intensity", a bar with the share of time in each heart rate zone. It is not selected by default.
- The lists of activities have a column "Intensity (Pace)", a bar with the share of time in each pace zone of the sport. It is not selected by default and stays empty for sports without own pace zones.
- The list of activities can be filtered with the fields of the search. The filters are part of the address, are shown above the list and can be removed one by one.
- New statistic *Best efforts*: a curve and a table of the best paces for distances and durations in running and of the highest power in cycling, for one period and compared with another one (#877). Existing accounts install it in the plugin settings.
- The statistic *Best efforts* shows the critical speed in running: the speed that can be sustained for a long time, estimated from the best times over 400 m, 800 m and 5 km, with its trend per month (#877). Uphill and downhill are converted to a flat course. Migration: `Version20270101170000`, run *Calculate missing best efforts* in the database cleanup afterwards.
- The glossary explains the Eddington number, the best efforts, the critical speed and the grade adjusted pace. The statistics and the activity page link to it.
- All entries of the glossary are available in English and German, the note about missing translations is gone. New entries explain the lactate threshold, the recovery time, the sweat loss, the energy and the detection of activity types, and the FIT details link to them.
- New statistic *Intensity distribution*: the time below, between and above the two thresholds with the polarization index, for one sport and period (#877). The thresholds are new settings of each sport. *Calculate missing heart rate distributions* in the database cleanup fills existing activities, and existing accounts install the statistic in the plugin settings. Migration: `Version20270101190000`.
- The page of a long and steady activity shows the aerobic decoupling: how much the grade adjusted pace (running) or the measured power (other sports) per heartbeat drops from the first to the second half (#877). It appears from 60 minutes and up to a variability index of 1.05.
- New statistic *Explorer tiles*: the visited tiles of the map (zoom level 14), the largest square and the largest cluster, for one sport and period, with new tiles highlighted and a chart of the tiles over time (#877). Only the owner of the account can see it. *Calculate missing tiles* in the database cleanup fills existing routes, and existing accounts install the statistic in the plugin settings. Migration: `Version20270101200000`.
- The statistic *Explorer tiles* can show small tiles (zoom level 17, about 200 m in Central Europe) instead of the large ones. Running starts with the small tiles. The largest square shows the length of its sides (#877). Migration: `Version20270102000000`, run *Calculate missing tiles* in the database cleanup afterwards.
- The trend analysis offers the training load of the device. Activities without this value are left out.
- Dark theme: all pages follow the light or dark setting of the device. *Color theme* in the general settings selects one of them for the account.

#### Changed

- Without thresholds, the statistic *Intensity distribution* and the sport settings suggest starting values for running (82 % and 93 % of the maximal heart rate) and cycling (73 % and 89 %). The glossary names the studies behind them.
- Paces show their complete unit everywhere, e.g. 5:30 min/km instead of 5:30/km, also in headings of tables and in charts.
- The sport filter of the statistics shows "All sports" instead of "All".
- The lists of activities, the calendar and the search results are tables with one column for each value. The columns can be chosen and ordered above the lists; new accounts start with twelve of them. Columns that do not fit are left out, and so are columns without any value.
- Abbreviated headings of tables show their full name on hover.
- The average in the charts of an activity has the main color of the theme.
- The panels are part of each page and no longer loaded afterwards.
- Computed laps of an activity have the layout of the manual laps: values of each lap instead of sums, the difference to the average pace, and the average.
- All statistics share the chosen sport and period until the logout.
- The checkboxes of the database cleanup are aligned in both columns.
- The panel "Calculations" hides the monotony and the training strain by default. Accounts that have saved the settings of the panel keep their choice. To show both values, enable *Show: Monotony/TS* in the plugin settings.

#### Fixed

- The panel *Prognosis* shows the pace in the unit of the running sport instead of km/h.
- Saving several pace zones with an invalid pace shows the messages next to the fields instead of an error page. The fields show the complete unit, e.g. min/km, and accept whole minutes, so 6 becomes 6:00.
- "Pace" is translated with "Tempo" everywhere in German.

#### Removed

- The values of the dataset have no CSS styles anymore. Styles of existing accounts are deleted. Migration: `Version20270101140000`.

### 2026-12-31

#### Added

- The details of an activity show the name of the imported file. The name of activities that are already imported stays unknown. Migration: `Version20261231120000`.
- CI publishes an SPDX software bill of materials, license notices and PHP extension versions from the built development Docker image. See the [component inventory](docs/licensing/components.md#built-docker-image).
- Python poster installations verify pinned PyPI archive hashes and use pinned build tools. Docker and LAMP use the same lockfiles; the two Git-sourced packages are installed separately.
- `runalyze:system:status` reports a missing or outdated timezone index and then returns exit code 1.
- LAMP servers download the current list of disposable email domains every week. Existing servers get the job with the crontab of the [update procedure](docs/lamp-installation.md#update).
- `runalyze:system:status` shows if the place index is available. A missing place index does not change the exit code.
- The statistics plugin "Eddington number" shows the numbers of a sport for distance, duration, elevation and TRIMP: in total or for one year with a bar chart, and the change from year to year. The sports are chosen in the settings of the plugin. **Existing accounts have to install it in the plugin settings.**
- Each sport can have its own first month of the season, for example November for skiing. Without a choice, the season is the calendar year. Migration: `Version20261228160000`.

#### Changed

- The menu lists all active statistics and all tools directly, the tools below the headings of their former overview page. The page "Tools" is gone. Hidden statistics are no longer in the menu. **If you miss a statistic, enable it in the plugin settings.** New accounts start with all statistics enabled.
- Imported activities without a title in the file get the place of the start and the sport as title, for example "Houyet Cycling", instead of the file name. Without GPS data, the title is the sport. The place comes from a local index of GeoNames data, so no service receives the start position. Existing LAMP installations must run `php bin/download-data.php places` once. See [Updating](docs/wiki/Updating.md#updating-to-the-state-of-2026-12-31-or-later).
- `OSM_OVERPASS_URL` accepts several servers, separated by commas. If a server does not answer, the lookup of route names requests the next one. See [Configuration](https://github.com/lowtower/Runalyze/wiki/Configuration).
- The lookup of route names sends a simplified track and a query that needs less work on the Overpass server. Route names of long activities can differ from earlier lookups, because the query follows the track more closely.
- If there is no named element at the track, the lookup of route names uses settlements within 250 m. This helps for virtual routes that do not follow real ways.
- The lookup of route names no longer adds tourist information, such as display boards, to the notes. If a new lookup has nothing for the notes, it removes the block of an earlier lookup. Existing activities are not changed.
- If an Overpass server aborts the query, the lookup reports a failure or requests the next server. Before, it looked like a route without names.
- The pages, emails, shared links and the installer show the new wordmark. On wide screens the narrow menu shows the name below the curves of the logo.
- All pages have the same layout as the overview: the panels are next to the calendar, the activities, the statistics, a single activity and the administration too. The titles of all pages have the same size and position.
- With a mouse, the menu on wide screens only shows its icons. Next to them it opens the entries of the item below the mouse. It stays open next to the page if the page belongs to one of its groups.
- The statistics are entries of the menu below "Analysis" instead of tabs above each statistic. Statistics plugins need the new method `getIcon()`.
- The overview shows a larger route for each activity of the week. Activities of a day in the same area share one sketch. The whole area opens the activity. Each activity has the symbol of its sport and its duration.
- The totals of the week contain all sports, with one row for each sport. The bar of the weekly goal names its sport, the distance and the goal.
- A new button next to "Add" hides the column with the panels, the browser remembers it.
- Buttons, links, the logo and the favicon use the darker blue of the menu in the light theme. Buttons in emails use the same blue.
- [Server backups](docs/lamp-installation.md#back-up) no longer contain the timezone index and downloaded terrain tiles. The restore steps create the index again.

#### Fixed

- Imports of activities in Xinjiang get the official time of China again. The new timezone index had left their timezone empty. In other areas where timezones overlap, imports set the offset if all of them agree on it.

#### Changed

- Tooltips and the loading indicator have the colors of the new design (#706). The columns of sortable tables show the current direction.
- The search has a new design (#706): the conditions are grouped by topic, and a group is open if one of its filters is used. The results are a list without horizontal scrolling. It shows date, sport, title, distance, duration, pace, elevation, energy, heart rate, VO2max and TRIMP. All other values open with a button, and empty values are left out. The list of activities uses the same rows and no longer depends on the configured dataset.
- The menu of an activity in lists opens with a click instead of hovering, so it works with touch and the keyboard.
- The tools overview has a new design, the heading "Gimmick" is only shown if the poster generator is available.
- The colors for TRIMP values and distances have enough contrast.

#### Fixed

- The search form keeps the selected number of results per page.

### 2026-12-30

#### Added

- The [LAMP installer](docs/lamp-installation.md#automated-installation) provisions a fresh Ubuntu 26.04 server. The console and browser share installation checks and first administrator setup.
- Operators can check the installation with `runalyze:system:status`, preview migrations with `runalyze:update --dry-run` and run scheduled cleanup with `runalyze:cleanup`.
- [Server backups](docs/lamp-installation.md#back-up) always record the Git revision. Use `--include-source` to add the committed code. Checksums cover all saved files.

#### Changed

- Fresh MariaDB installations use the updated schema and migration history. Existing installations still need [the update procedure](docs/lamp-installation.md#update).
- Sport and weather icons now use Material Symbols Rounded SVGs instead of the Icons8 and Forecast Font icon fonts. Existing sport icon choices remain compatible.
- The timezone of an activity comes from a local index of the 2026f boundaries, without SpatiaLite. Existing installations need Python 3.11 or later and must run `php bin/download-data.php timezone` once. See [Updating](https://github.com/lowtower/Runalyze/wiki/Updating).
- Interactive maps use current HTTPS endpoints and provider attribution. CARTO now requires `CARTO_API_KEY`. Mapbox Outdoors and Thunderforest use their supported APIs. See [Configuration](https://github.com/lowtower/Runalyze/wiki/Configuration).

#### Fixed

- Weather values in the activity view and edit form now display consistent linked data-source and license credits for known providers, including cached values. Historical sources and existing weather values remain unchanged. Compact activity, search and public athlete tables use one weather footnote per activity, preferably next to the weather icon, with distinct source credits below the table.

#### Removed

- The unused browser Geohash library is no longer bundled. Server-side Geohash calculations and stored routes are unchanged.
- Retired or unverified map tile endpoints have been removed, including the old HERE, Stamen, Google and Esri layers. A saved unavailable layer falls back to OpenStreetMap.
- The legacy Perl FIT reader has been removed. Build the Go FIT decoder when updating if you previously used Perl. An empty `FIT_DECODER_PATH` uses the default Go executable.

### 2026-12-29

#### Changed

- Runalyze has a new logo in the colors of the new design, with a version for dark
  backgrounds. Its curves follow the dots of the old logo. The browser tab, the
  home screen of phones, the sign-in page and the emails use it as well.

#### Fixed

- FIT files from Biketerra now import even when a developer field such as
  `draft_percent` has no native message number.

### 2026-12-28

**Migrations required:** `Version20261228180000` deletes the stored setting for
the background image, `Version20261228220000` the one for scrolling tables,
`Version20261228230000` the one for the axis of the laps chart.

#### Added

- Tailwind CSS, daisyUI, the font Archivo and the colors of the new design are
  part of the frontend build. Runalyze now needs at least Chrome 111, Safari 16.4 or Firefox 128.
- Cards, tables, forms and other components of the new design exist as Twig
  components. A sample page shows them at `/_ui`, only in the development
  environment.

#### Changed

- Signed-in pages have a new frame: a sidebar with all menu entries on wide
  screens, a bar at the bottom and a menu on small ones. The upload is always
  one or two clicks away. The content of the pages looks the same as before.
- The calendar, the list of all activities and the analysis have their own pages
  in the navigation. An activity opens below the calendar or the list.
- The overview starts with one week instead of the calendar: progress towards the
  weekly goal of the Goals panel, one card for each day with a sketch of the
  route, and the latest activities. Without a goal it shows the main sport.
- The overview compares the last twelve months with the monthly goal. The statistics
  are only on the page "Analysis" now, their weeks and months open the calendar.
- The panels are beside the week on wide screens and below it, in one or two
  columns, on smaller ones.
- The panels of the overview are cards of the new design. The menu of a panel
  contains its functions, its configuration and the buttons for the order.
- The tables of laps have a bar for each lap instead of a separate chart. It shows how
  much faster or slower the lap was than the goal or the average. The setting for the
  axis of the chart is obsolete. The tables of zones fit on phones.
- The upload, the selection of activities after an upload and the multi editor have the new
  design. Files can be dropped on the upload form. On phones the list of the multi editor is
  above the form and no longer covers it.
- The general settings, the account, the privacy settings, the API tokens and the
  two-factor authentication have the new design. Long explanations open with a
  button beside the field. After saving, notes such as a recalculated value stay
  visible instead of disappearing after a few seconds.
- The dataset, the list of plugins and the configuration of each plugin have the new design.
  The position of a row can be changed with the keyboard. The fields for CSS in the dataset
  are hidden until they are needed.
- The sports, activity types, tags, equipment, body values and the details of a race have
  the new design. The lists show the details of an entry below its name instead of in a wide
  table, and the icon of a sport is chosen from a grid.
- The form of an activity has the new design. It needs less space, works better on
  phones, and a collapsed section opens if one of its fields has an error.
- Fields with several values, such as tags and equipment, use
  [Tom Select](https://tom-select.js.org/) instead of Chosen. They work better
  with the keyboard and on touchscreens.
- The public page of an activity and the widget for other websites (iframe) have
  the new design. The widget leaves out values that are missing, and its map uses
  the space that is left.
- Maps draw routes in the color of the theme. A tap on the route shows distance and
  time. On touchscreens, one finger scrolls the page and two fingers move the map;
  in fullscreen, one finger moves it.
- Failed imports show a short translated reason instead of the English message
  of the parser. The technical details are in `var/log/activity_uploads.log`.
  Other hard-coded English texts of forms, mails, the activity feed and the race
  performance chart are translatable as well, and so are the texts of the
  JavaScript modules.
- The elevation correction uses the
  [Terrain Tiles](https://registry.opendata.aws/terrain-tiles/) on AWS instead of
  SRTM files from CGIAR. The server downloads missing tiles and keeps them in
  `data/terrain-tiles`. **Set `TERRAIN_TILES_DOWNLOAD=false` to disable the
  download.**
- The remaining English texts of the interface have a German translation,
  including validation messages.
- The Docker files moved from `docker/` to `deploy/docker/`. **Adjust Compose
  overrides that refer to the old directory** and rebuild the development image.
- `TTBIN_PATH` is an absolute path, by default `/usr/local/bin/ttbincnv`.
  **Remove an old value from `.env.local`.**

#### Fixed

- TomTom files (`*.ttbin`) can be imported again. The bundled program did not
  start any more. Servers have to build it, see
  [TomTom files](docs/lamp-installation.md#tomtom-files).
- An empty mail address in the account settings shows a message instead of an error
  page.
- The setting for the heart rate unit shows "% HRmax" instead of "&#37; HRmax". The
  link to the sports configuration after changing the unit of distances works again.
- Activities can be saved again after laps were added, copied or removed in the form. The
  form also shows errors that do not belong to a single field.
- The list of sports marks only main sports as such, and the activity types only quality sessions.
  Before, all of them were marked.
- The names of the training effect, such as "Tempo", are easier to read because of darker
  colors. The description of the panel "Calculations" no longer shows HTML tags.
- The labels of the database cleanup no longer show HTML tags.
- Activities from FIT, TTBIN and KMZ files without a title get the name of the
  uploaded file instead of the converted one, for example `run.fit` instead of
  `run.fittemp`. Activities from ZIP archives no longer get the name of the
  archive in front. Existing activities are not changed.

#### Removed

- The SRTM tiles in `data/srtm` and the support for them. CGIAR does not allow
  their redistribution.
- The setting for the background image and the images themselves. The new design
  has a plain background.
- The setting to show the rows of an activity in full height. The tables no longer
  scroll and always show all laps.

### 2026-12-27

#### Added

- The backup page exports all activities as TCX or GPX files in one ZIP
  archive, together with the table `activities.csv`.
- Each sport can have its own pace zones. They also apply to older activities.
  Sports without own zones keep the fixed steps.
- A notification appears when a piece of equipment reaches the maximal distance
  or duration of its category.
- TCX, GPX and FITLOG exports contain the sport and the notes, GPX and FITLOG
  also the title, and TCX the energy. The import reads the sport of GPX files
  and the title and notes of FITLOG files.
- The guide [Upgrade from v4.3](https://github.com/lowtower/Runalyze/wiki/Upgrade-from-v4.3) describes how
  to move an installation of v4.3 to version 5.0.

**Migrations required:** `Version20261227120000` and `Version20261227180000`. The
last one converts all tables to `utf8mb4` and is irreversible.

#### Changed

- A Go program reads FIT files instead of the Perl script and knows the names of
  newer devices and sports. **Servers need Go to build it**, see
  [LAMP installation](docs/lamp-installation.md#install). With an empty
  `FIT_DECODER_PATH`, the Perl script reads the files as before.
- Imported altitudes keep one decimal, so the calculated ascent can differ
  slightly. Existing activities are not changed.
- The title of an imported activity comes from the file, for example the track
  name (GPX), the workout name (FIT) or the course name (TCX). The file name is
  only used if the file has no title. Existing activities are not changed.
- The windows of the data browser, the plugins and the sum charts have new
  addresses. Pages that were open during the update must be reloaded.
- Pages and mails declare their language, and images have alternative texts for
  screen readers.

#### Fixed

- Texts can contain emojis. Saving an activity with an emoji in the title failed.
- KML files with the prefix `kml:` can be imported.
- Some windows and the link that opens an activity in a new tab work if
  RUNALYZE is installed in a subdirectory.
- The FIT details are translated and show the training benefit as text instead
  of HTML code.
- Unknown points in the elevation data counted as 0 m in the recalculation, the
  laps and the elevation info. Some activities got far too much elevation, and
  the database cleanup could fail.
- A lap without a distance can be saved.
- The tag statistics offer the tags when no tag has been selected yet.
- Saving the edit form of an activity no longer sets the seconds of the start
  time to 0. The time field now shows the seconds.
- Whether an activity took place at night is calculated with the time zone of
  the activity. Existing activities keep their value until their time, duration
  or offset changes.
- The last lap of laps by time no longer contains the whole rest of the
  activity.
- Posters no longer draw a line across the gap after a pause in another place.
- The database update in the browser says that no update is needed if the
  database is up to date.

#### Removed

- The setting `INKSCAPE_PATH`. Posters are always converted with
  `rsvg-convert`.

### 2026-12-26

#### Added

- The button "Find route name" in the edit form looks up the route name of an
  existing activity. It requires `OSM_OVERPASS_URL` and GPS data.
- Activities store whether their calories come from the device, are estimated
  or were entered by hand. Estimated values are marked in the activity view.
  The source of existing activities is unknown.

**Migration required:** `Version20261226120000`.

#### Changed

- The training benefit "Pace" is called "Tempo", as on Garmin devices, and an
  unknown benefit is shown as "-".
- The code moved from `inc/` and `src/CoreBundle/` to the default layout of
  Symfony, with the namespace `App`. **Let the queued backups and posters
  finish before the update**, because they cannot be processed afterwards. All
  users have to sign in again.
- Browsers only run scripts that RUNALYZE serves itself
  (Content-Security-Policy). Twig escapes the values in nearly all templates.
- Date fields and the calendar of the data browser use the date fields of the
  browser. Week numbers and the overview of three months are gone. Old search
  links still work.
- All browser libraries come from npm. Uppy replaces Fine Uploader, Luxon
  replaces Moment, and Font Awesome is updated to version 7.
- Race results, the VO2max analysis and the multi editor load much faster for
  large accounts, and backups are created in less than half the time. The
  backup files are about 5 % larger.
- `OSM_OVERPASS_URL` points to `overpass.private.coffee` by default.
- Weather and elevation services pause for 60 seconds after every server error,
  and Overpass after a failed route name lookup. Activities that are imported
  during this pause get no route name.
- The HTML export of an activity no longer loads a script from runalyze.com.

#### Fixed

- The free text style of a dataset column could run scripts in the browser of
  visitors of the public athlete page.
- FIT files with a generic sport and a sub-sport got a wrong sport, for example
  rowing for an elliptical workout. Activities that are already stored are not
  changed.
- FIT files with an unknown lap intensity or self-evaluation can be imported.
- Strength exercises of the category "hip raise" show their name.
- Durations just below a full minute and negative durations are shown
  correctly.
- TRIMP and the prognosis no longer fail with unusual heart rates or race
  results.
- Units of imported files: lactate threshold pace (FIT), lap times (Sigma SLF
  4), pool length (Suunto), distances in feet (Polar HRM) and temperatures of
  0 °C (PWX and FITLOG). Activities that are already stored are not changed.
- The altitude of a FIT file counts as barometric only if the device has a
  barometer. Files without a list of sensors are treated as before.
- An average power that was entered by hand for a ride is kept.
- `runalyze:activity:bulk-import` uses the time zone of the account instead of
  the server for files without GPS data.
- The search, ANOVA, trend analysis, age grade and shape use the local date of
  the account.
- Failed requests to weather and elevation services no longer write the
  coordinates of an activity to the log.
- Backups that contain IDs or accounts in their rows are rejected. An uploaded
  file could use up the IDs of a table for all accounts.
- The result of a backup import lists the relations between tags and
  activities.
- The RSS feed of an athlete showed `&nbsp;` as text.
- An unknown export format returns 404 instead of an empty page.

#### Removed

- The option "Clear your personal cache" of the database cleanup. It had no
  effect.
- Most SRTM tiles in `data/srtm`, which were only committed for tests.

### 2026-12-25

#### Added

- `deploy/lamp/backup.sh` saves the database, the files and the revision of the
  code. The [LAMP guide](docs/lamp-installation.md#restore) describes how to
  restore them.
- New activities without calories get an estimate from heart rate, duration,
  gender, age and weight. Without these values, the calories per hour of the
  sport are used as before.
- TCX, GPX and FITLOG exports contain pauses.
- The administration has an overview page and shows the access history of an
  account, including account switches and deleted accounts.
- Administrators can grant and revoke administrator rights, disable two-factor
  authentication, revoke API tokens, resend activation mails and delete
  accounts with all their data and files.
- Administrators can send notifications to all accounts or to those with one
  language.
- The system page lists failed background jobs to retry or remove them, shows
  pending migrations and directories without write access, and sends a test
  mail.

#### Changed

- The nightly cron job also deletes expired notifications and registrations
  that were not activated within seven days. **Existing servers need the new
  cron file**: `sudo cp deploy/lamp/crontab /etc/cron.d/runalyze`.
- The application sends the headers against embedding by other sites itself.
  Shared activities can still be embedded. Existing servers should take over
  the header lines of `deploy/lamp/apache.conf`.
- The administration shows a warning if `SYMFONY_TRUSTED_HOSTS` is not set.
- The statistics of the public athlete page include private activities only if
  the owner shows them in the list, so the numbers can be lower than before.
  Route names are hidden together with the map.
- "Pace plot: Ignore outliers" replaces single peaks instead of only limiting
  the axis.
- Backups, recalculations and bulk imports need much less memory for large
  accounts.
- After a failed connection, a weather or elevation service is not requested
  for 60 seconds.
- Deleting your own account removes its backups, posters and uploaded files
  immediately.
- `runalyze:cleanup:registrations` counts from the last activation mail that
  an administrator sent again, and keeps activated accounts with an empty
  activation hash.
- One uploaded file can extract at most 10,000 files and 1 GiB. Formats that
  are read completely into memory are limited to 100 MiB per file, and
  converting a FIT or TTBIN file stops after 60 seconds.
- Backups with columns that do not have the exact expected name are rejected.
  Damaged or extremely compressed backups are rejected with a message, and
  nothing is imported or deleted.

#### Fixed

- The activity page of races with distance data failed.
- Activity pages, statistics and the dashboard no longer fail with incomplete
  or invalid stored values.
- A clock change during an activity no longer creates a gap or loses records
  (FIT, TCX and Suunto XML).
- Imports distinguish a missing altitude or temperature from the value 0.
- The second and every further pause of FIT, PWX and FITLOG files is stored at
  the correct position. Activities that are already stored are not changed.
- The ascent and descent of new activities without an elevation series are
  kept.
- The SQL backup keeps the values `0` and `''` instead of writing `NULL`.
- The import setting "Detect pauses" has an effect. It applies to TCX files.
- Invalid responses of weather and elevation services no longer stop an import.
- Links for password recovery and account deletion become invalid when the
  password or mail address changes.
- The sports panel starts the week, month and year in the time zone of the
  account, and "Show week" opens the correct week.
- Deleting sports, activity types, equipment and tags, changing plugins, race
  results and mail settings, and uploading files require a protected POST
  request, so links on other sites cannot trigger them.
- Texts from imported files and user input were printed as HTML in some
  places, including publicly shared activities.
- Tags of other accounts could be attached to an activity and their names
  read.
- Damaged activity files no longer stop the whole upload.
- The calendar, search, VO2max and new activity pages no longer fail with
  invalid parameters or missing values.
- The glossary page about the training effect works again, and glossary pages
  opened directly have a layout.

### 2026-12-24

#### Added

- Installation on a LAMP server with Apache, PHP-FPM and MariaDB, see
  [LAMP installation](docs/lamp-installation.md). A cron job replaces the
  permanent workers, and CI tests the installation.
- `runalyze:install:check` warns about PHP releases before 8.5.14, because
  they contain known bugs.

#### Changed

- Docker is only used for development and tests. It needs one worker instead
  of several, Mailpit replaces MailHog, and MariaDB 11.8 replaces 12.3. **The
  development database starts empty**, see
  [Moving the database](deploy/docker/README.md#moving-the-database-from-mariadb-123-to-118).
- Request limits are stored in files. Redis is no longer needed.
- An installation can restrict the accepted host names with
  `SYMFONY_TRUSTED_HOSTS`. Set it on every server, because links in password
  mails contain the requested host name.

#### Fixed

- Exported GPX, TCX and FITLOG files contain the correct time offset.
  Imported activities get the correct offset near a clock change, and years in
  posters and filters start at local midnight.
- Public activities respect the route privacy of their owner for other
  signed-in accounts too. The public feed leaves out notes and the time of
  day of private activities.
- Changing the elevation data of an activity requires a protected POST
  request.

#### Removed

- The production setup with Docker Compose, its images and release scripts.
  Move the database, the `data` volume and `APP_SECRET` to a LAMP server.
- The unused Garmin queue. The import of Garmin FIT files is not affected.

### 2026-12-23

#### Added

- Optional two-factor authentication with an authenticator app and recovery
  codes, see
  [Two-factor authentication](https://github.com/lowtower/Runalyze/wiki/Two-Factor-Authentication).
- API tokens that upload scripts use instead of the password. Accounts with
  two-factor authentication need one for `/api/import/activity`; their
  password is rejected there.
- Open-Meteo as an optional source of historical weather
  (`OPEN_METEO_ENABLED=true`). The free service is limited to non-commercial
  use.

**Migration required:** `Version20261223120000`.

#### Changed

- The application runs on Symfony 8.2.
- Deleting an account requires the current password. The link in the mail
  expires after 24 hours and leads to a form that confirms the deletion. Links
  from previous versions are rejected.
- Administrators have to enter their password again for the administration
  area if their last login was more than 30 minutes ago.
- A suspended account loses access during a running session, and wrong
  passwords at the API are throttled.
- Queued messages are signed. **All queues must be empty before updating**,
  because messages without a signature are rejected, see
  [Queued jobs](docs/import-and-worker-operations.md).
- OpenWeatherMap and GeoNames are requested via HTTPS. The elevation source
  Google Maps has been removed.

#### Fixed

- Weather of imported activities is looked up for their actual time instead
  of being off by the UTC offset.
- Activities without position can be imported when Meteostat is configured.
- Slow weather and elevation services no longer block requests for long.

### 2026-12-22

#### Added

- Administration area to find, suspend and restore accounts and to see the
  system status. Administrators can switch to accounts that allow support
  access; every page is marked while they do.
- A fresh installation creates the first administrator.

**Migrations required:** `Version20261211180000` and `Version20261219120000`.

#### Changed

- Fresh installations and upgraded databases now have the same schema.

#### Fixed

- Databases from 2016 and 2017 can be upgraded again.
- Deleting a sport also deletes its activity types.

**Migration required:** `Version20261222120000`. It is irreversible and can
take a while with many activities. It stops before changing anything if an
account has several sports with the same internal sport, or if additional
splits are not valid JSON.

### 2026-08 to 2026-12

#### Changed

- The application runs on PHP 8.5 and Symfony 8 (previously PHP 7.4).
- Backups and posters are generated by Symfony Messenger workers.

**Migrations required:** `Version20260609135319`, `Version20260901000000`,
`Version20260904000000`, `Version20260904094314`, `Version20260921181630`,
`Version20260924120000` and `Version20261101120000`. The last two are irreversible.

### 2026-06-11

#### Changed

- Set HTTP client `User-Agent` for `Overpass` calls so the public
  `https://overpass-api.de/api/interpreter` endpoint can be used again instead
  of the preferred `overpass.kumi.systems`, which has been unstable.
- Adapt unit tests to run without problems on Debian Trixie. The project base
  is still PHP 7.4, which is available there via `deb.sury.org`.

### 2025-11-01

#### Added

- Auto-mapping of FIT `WorkoutName` to training types: add the types to your
  sport with the same (workout) name as in Garmin. Works in batch import only;
  auto detection (interval, regeneration run, tempo run, basic endurance) and
  Pace Goal have higher priority. Names must match your database language.
  The Garmin workout name is shown in the notes of imported activities if it
  is stored in the FIT file.

#### Fixed

- Representation of lactate threshold pace in the "fit detail" section of a
  selected activity.

### 2025-10-07

#### Added

- FIT import of calories in rest (`training.kcal_rest`), training effect
  benefit (1=Recovery … 7=Sprint, `training.fit_training_effect_benefit`),
  sweat loss in ml (`training.fit_sweat_loss`) and lactate threshold pace
  (`fit_lactate_threshold_pace_ms` in m/s). All values are shown in the
  "fit detail" section; training effect benefit is also available in the
  dataset.
- FIT custom targets for cadence and power (in addition to pace and heart
  rate); shown as new columns in the laps window.
- New `with_goal` dataset key (`training.with_goal`): marks activities based
  on a Garmin Pace-Pro plan or custom targets (pace, HR, cadence, power).
  It does not indicate whether the goal was reached.

**Migration required:** `Version20251007210000` (sets `with_goal` for
existing activities).

### 2025-05-17

#### Added

- Auto detection of training type "Basic Endurance" (GA) while importing,
  based on Garmin self-evaluation (perceived effort = 1, feel = 4). Requires a
  training type with shortcut GA for your sport; batch import only.

#### Changed

- Interval (IT) auto detection requires at least 3 interval laps with 2
  recovery laps (previously 4 laps).

### 2024-05-31

#### Added

- Lap intensity: supports values beyond active/resting (recovery, warmup,
  cooldown), imported from FIT workout information, editable in the activity
  form and shown as a new laps column when present. Still stored in
  `training.splits`; active laps have no char.
- FIT workout custom targets for pace or heart rate as new laps columns,
  stored in `training.splits_additional` (unit m/s).

#### Changed

- Wider laps window to show more columns.
- Dataset "Settings" entry contains the sub-menu items of Tools.

### 2024-05-21

#### Added

- Quick/shortcut sport filters (sport icons) in the data browser header, up to
  7 recent sports of the selected time range.
- Percent bars in the data view background for pace and heart rate cells.
  Heart rate uses the user's rest/max HR (hardcoded fallbacks in
  `src/Component/Dataset/Column/HeartrateAverage.php`); pace supports running,
  cycling and swimming with hardcoded ranges in
  `src/Component/Dataset/Column/Pace.php` (time-based gray, decimal-based blue).

#### Changed

- Larger, optimized navigation icons in the header (calendar, previous, next,
  today) for easier tablet usage.

### 2024-05-09

#### Added

- "Open activity in new browser tab/window" dataset key (enable it in the
  dataset configuration).
- FIT import of `max_hr_user`, `hr_zone_bounds` and `fit_seconds_hr_zones`.
- Optional creation of a new body-CR entry when the imported maximal
  heart rate changes (configuration > activity form > "Import max
  heart-rate"; disabled by default, batch import only, main sport only).
- Per-sport heart-rate zone bounds in the sports configuration dialog
  (`sports.hr_zone_bounds`).

#### Changed

- Heart-rate zone widget uses FIT zones (`hr_zone_bounds`) with priority
  activity zones > sport zones > default zones; defaults remain 10-percent
  steps of max HR. `fit_seconds_hr_zones` is stored but not yet displayed.
- Default page (index) is now the login page instead of the register page.

#### Fixed

- 500 error when opening some swim activities.
- Data browser falling back to the current month instead of the previous
  selection after some actions (e.g. editing an activity).

**Migration required:** `Version20240516200000`.

### 2023-11-18

#### Added

- Garmin "Run/Walk recognition" (3 new `training` columns, shown in
  "Miscellaneous" > "Fit details", with a new glossary entry) and PacePro
  support ("Pace Goal"): the plan and the differences of a run activity are
  compared in the "Laps" panel > "Pace Goal"; values are stored as JSON in
  `training.pace_goal`. Auto detection of the "Pace Goal" training type (PG,
  batch import only). Editing distance/duration of such an activity shows a
  warning in the panel.

**Migration required:** `Version20231115200000`.

### 2023-03-26

#### Added

- Detailed 100-meter interval table for pool swimming (pace, SWOLF, strokes
  and difference to the previous interval).

#### Fixed

- Calculation of lanes, strokes and SWOLF in the laps table when rest lanes
  are included; optimized representation of swimming rest lanes in the lanes
  table/widget.

### 2023-03-25

#### Added

- New sport activity HIIT Cardio for Garmin HIIT and Cardio workouts,
  recognised while importing.

### 2023-03-12

#### Changed

- For imported activities based on a workout, the workout name is added to
  the activity note.

### 2023-03-06

#### Changed

- Upgrade to PHP 7.4 and Debian 11 (base of this fork at that time):
  PHPUnit v8.5 with test adaptions, minor dependency updates, poster
  generation (type circular) adapted to inkscape v1.0.2.

### 2023-02-26

#### Fixed

- Mismatch between lap table and lap popup: an additional one-second round
  was shown in the popup for some activities.

### 2023-02-25

#### Changed

- Route network: base limit for displayed routes increased from 50 to 250
  (`ROUTES_PER_INTERVAL` in
  [RouteNetworkPresenter.php](plugins/Statistics/Strecken/RouteNetworkPresenter.php));
  new "Position interval" setting shows only every n-th GPS position (up to
  1250 routes with every fifth position); tooltips with date, name and
  distance on the routenet page.

### 2023-02-19

#### Added

- New sport activity E-MTB Mountain, recognised while importing from Garmin
  Fenix 6.

### 2023-02-05

#### Added

- More swimming details in the laps table: strokes/lane, SWOLF,
  SWOLF-cycles, total lanes and total strokes per active lane (derived from
  the `swimdata` array); total strokes per lane additionally stored in
  `training.splits_additional` for SQL analysis.
- Calories per lap in the laps table.

### 2023-02-03

#### Added

- Strength training details (weight, repetitions, exercise names) stored in
  the new JSON field `training.splits_additional` (structure:
  `src/Services/Import/Parser/FitSplitsAdditionals.php`), displayed
  dynamically in the laps window. Limitation: not updated when the activity
  is edited afterwards (general Runalyze behavior).

**Migration required:** `20230201200000`.

### 2023-01-11

#### Fixed

- Read-only power value is no longer lost when updating an activity via the
  edit dialog.

#### Changed

- Borg RPE scale (6–20) replaced by the Borg CR10 scale (1–10) with emojis
  for self-evaluation feeling; glossary adapted. An imported Fenix
  self-evaluation effort is used for the RPE unless the activity type was
  auto-detected from it (see 2022-12-07). Existing
  `training.fit_self_evaluation_perceived_effort` values are assumed to be
  RPE during migration.

**Migration required:** `20230111150000` (migrates existing values to Borg
CR10).

### 2023-01-08

#### Added

- Sports assignment on equipment level (previously only on equipment types)
  for better automatic assignment during bulk imports; assignment without a
  sport on the equipment is now possible (meaning: no auto assignment).

#### Fixed

- Equipment duration and distance are decreased when an activity is deleted.

Limitations: automatic equipment assignment works only during bulk import;
if multiple active equipments for one type are found, nothing is assigned.
When removing a sport from an equipment type, remove it from its equipments
as well. The backup feature may no longer work with these changes — test
before production use.

**Migration required:** `20230101190000` (creates table
`runalyze_equipment_spor`).

### 2022-12-29

#### Changed

- Weather loading is processed only for outdoor activities during bulk
  import. HTTP proxy support via `weather_proxy` for OpenWeatherMap and
  MeteostatNet; a failing MeteostatNet request throws an exception.

#### Fixed

- JavaScript error in the dataview datepicker; the datepicker now offers 20
  previous years.

### 2022-12-27

#### Added

- Route name, cities and additional information retrieved from the
  OpenStreetMap Overpass API while bulk importing: peaks and saddles (by
  elevation), places (city > town > village > hamlet), huts, waters,
  forests, hiking ways and tourism information. The German OSM `name` is
  preferred where available. Results are stored in `training.route`,
  `route.name`, `route.cities` (limit 255 chars, cut clean) and appended to
  `training.notes` in a "Strecken-Info" section. Existing activities can be
  updated with
  `bin/console runalyze:activity:bulk-routeval --env=prod [--nexted] [--override] username trainingId`.
  Configure `osm_overpass_url` and/or `osm_overpass_proxy` (no
  determination without a configured URL).

### 2022-12-12

#### Changed

- Elevation storage for barometric devices: original elevations are stored
  only in `route.elevations_original` and the new flag
  `route.altitude_barometric` is set; barometric data are never corrected,
  even when elevation correction is configured. The elevation calculation
  window shows whether data come from a barometric device and whether they
  are corrected, and displays the device's ascent/descent for comparison.
  Existing routes default to `route.altitude_barometric = 0`; see the
  [database snippets](https://github.com/lowtower/Runalyze/wiki/Database)
  for the migration SQL.

**Migration required:** `20221212190000`.

### 2022-12-11

#### Added

- Pause table in the "Miscellaneous" section (only shown if pauses exist)
  and pause index in the Leaflet tooltip.
- GAP (gradient-adjusted pace) in the "Pace & heartrate" and
  "Pace & heartrate & elevation" diagrams; average heart rate for active
  rounds, GAP and FIT training effects in the combined table.

### 2022-12-07

#### Added

- Auto detection of training type "Tempo Run" (TR) while importing, based on
  Garmin self-evaluation (perceived effort = 10, feel = 1). Requires a
  training type with shortcut TR; batch import only.

### 2022-12-06

#### Added

- Garmin FIT "training load peak" (`training.fit_load_peak`): imported,
  available in the dataset, shown in the "FIT detail" section, with a new
  glossary entry.

**Migration required:** `20221206170000`.

### 2022-12-05

#### Changed

- Default decimal places for distances in detail views increased from 2 to 3
  (better for swimming distances).

### 2022-12-04

#### Added

- New sport activity "strength training", recognised while importing from
  Garmin Fenix 6. Limitation: only sets (active/rest) are stored as laps
  with duration; no cycles, types and weights on set level.
- New field `training.total_cycles` (total cycles/iterations of an activity;
  can be imported in other sports too), shown in the dataset and the
  "Miscellaneous" section.

#### Fixed

- Laps and lap details are now shown when no distance is stored and the
  sport is a "no distance" sport.

**Migration required:** `20221204190000`.

### 2022-11-29

#### Added

- Auto detection of training type "Regeneration Run" (RG) while importing,
  based on Garmin self-evaluation (perceived effort = 1, feel = 5). Requires
  a training type with shortcut RG; batch import only.

### 2022-11-28

#### Changed

- Temperature determination (`training.temperature`) now uses, in order: the
  average temperature from the FIT session, the average from FIT battery
  recordings (every 5 minutes), the average of stored track/continuous-data
  temperatures, and — on bulk import of outdoor sports — the external
  weather data. The dataset always shows the temperature when available,
  independent of indoor/outdoor.

### 2022-11-27

#### Added

- "Average heart rate for active rounds" (`training.pulse_avg_active`):
  calculated only from active laps, ignoring rest laps; shown in the
  heart-rate section (when it differs from the normal value), in the dataset
  and in the search form. With no inactive rounds, the normal average heart
  rate is set.

**Migration required:** `20221123203500` (fills `pulse_avg_active` with
`pulse_avg`).

### 2022-11-20

#### Changed

- Swimming: Garmin's rest laps (LAP button during rests) are considered —
  they are marked as "rest" and excluded from laps widgets and SWOLF
  calculation; the lanes widget shows more details; activity time is the
  real swimming time; trackdata-to-laps assignment optimized by time.
  Depends on `StrokeTypeProfile::BREAK`.

### 2022-08-30

#### Added

- New sport activities bouldering and indoor climbing, recognised while
  importing from Garmin Fenix 6. Limitation: route count/difficulty, rest
  times and some other values are not imported yet.

### 2022-08-29

#### Fixed

- Import of the power average produced by Stryd (thanks to tgradl).

### 2022-01-30

#### Added

- 12 new activity icons (climbing, snow activities, golf, kayak, tennis,
  surfing, ...) and the new sports snow shoeing and cross-country skiing,
  recognised while importing from Garmin Fenix 6.

### 2021-12-27

#### Added

- GAP (gradient-adjusted pace) value in the dataview, based on the existing
  Minetti algorithm; running only, not stored in the database.

### 2021-12-22

#### Fixed

- Missing continuous-data values are no longer replaced by 0 but stored as
  `null`; calculations and displays handle `null` values correctly (mostly
  affecting round details of running dynamics). Repair SQL for existing data
  (GroundContactTime, VerticalOscillation, GroundContactBalance) is in the
  [database snippets](https://github.com/lowtower/Runalyze/wiki/Database).

### 2021-12-20

#### Added

- Garmin respiration rate (average and maximum) and self-evaluation fields
  (feeling and perceived effort) from FIT activities: new `training` columns
  `fit_self_evaluation_feeling`, `fit_self_evaluation_perceived_effort`,
  `avg_respiration_rate`, `max_respiration_rate`; displayed and searchable in
  the dataview/activity table and the HRV detail section; all values shown
  in the "FIT details" section. Self-evaluation requires Fenix firmware
  19.20+ with self-evaluation enabled. Perceived effort is parsed with the
  `SelfEvaluationPerceivedEffort` enum the same way Garmin Connect shows it.

**Migration required:** `20211219161500`.

### 2021-12-19

#### Added

- Garmin "Performance Condition" (continuous value, not the single start/end
  values) stored in `runalyze_trackdata.performance_condition` and "Respiration
  Rate" stored in `runalyze_trackdata.respiration_rate` while importing FIT
  files; both shown as line diagrams (Miscellaneous panel / HRV panel).
  Diagrams fixed so that not every time tick needs a value.

**Migration required:** `20211215213500`.

### 2021-11-14

#### Added

- Garmin "Performance Condition" is now saved in the purpose column for the
  newest watches; shown as a value between -20/+20 in the "fit detail"
  section. Supported watches: Forerunner 640, 645, 935, 945, 735 and Fenix 3,
  5, 6. Values are stored in `runalyze_training.fit_hrv_analysis`; see the
  [database snippets](https://github.com/lowtower/Runalyze/wiki/Database) for
  the SQL to move existing values to `fit_performance_condition`.

#### Changed

- Upgraded web dependencies to newer versions (only JavaScript deps without
  build/app errors; affected `bower.json` and `web/vendor`).
- Upgraded to a newer Runalyze Glossary version (fixed commit
  `dev-master#d7e2540bf51dc1aabe4dbdce85af96e8203311b6`, seemingly the last
  version working with v4.3.0).

### 2021-11-09

#### Changed

- Upgraded PHP dependencies to newer versions (only deps with few or no code
  changes; affected composer files, vendor folder, database migrations and
  tests). The fork of `laufhannes/GpxTrackPoster` was moved to
  `codeproducer198/GpxTrackPoster` (commit from 2017-03-11).

### 2021-11-05

#### Added

- Test suite from the archived repository to secure dependency changes:
  database preparation script `tests/scripts/preparetests.sh` (one-time per
  DB instance) and wrapper script `tests/scripts/runtests.sh` (documents
  expected failures). The `tests` folder can be excluded in production.

### 2021-01-10

#### Added

- REST API endpoint `POST /api/import/activity` for uploading and importing
  activities for an account. The request must be `multipart/form-data`
  (multiple files per request); it uses the existing
  `ActivityBulkImportCommand`. HTTP 200 when all files were imported, 202 on
  duplicates or failures, 500 on technical errors; details and the command
  output are returned as `text/plain`. Example:

```sh
curl -k -u "<runalyze-account>:<pwd>" -H "Accept-Language: de,en" \
  -X POST https://<domain>/api/import/activity \
  -F 'file1=@afile.fit' -F 'file2=@another.fit' -w 'HttpCode: %{http_code}\n'
```

### 2021-01-02

#### Added

- Automatic equipment assignment during batch/bulk import: the main equipment
  of a sport is assigned to new activities. Only main equipment types with
  single choice are considered; a unique or time-ranged equipment must exist
  for the sport, otherwise nothing is assigned and a warning is logged.
  Multiple shoes (for example) cannot be mapped unambiguously.

#### Fixed

- "Start date" of an existing equipment is set to the stored date instead of
  the current date.

### 2020-11-09

#### Added

- Auto detection of training type "interval-training" (IT), batch import
  only. Configure a training type with shortcut IT for your sport to use it.

### 2020-11-04

#### Fixed

- Correlation of trackdata to laps/swim lanes.

### 2020-10-17

#### Added

- Import of heart rate and temperature of Fenix 6 for swimming activities
  (until 2020-11-04).

### 2020-10-07

#### Added

- Support for [meteostat](https://meteostat.net) historical weather data when
  editing an activity or during bulk import; enable with the new
  `meteostatnet_api_key` in `config.yml`.

### 2020-10-06

#### Fixed

- Weather data are now loaded for the time in the middle of the activity
  (start + duration / 2).

### 2020-09-29

#### Added

- FIT import of `fit_lactate_threshold_hr` and the device-original
  `fit_total_ascent`/`fit_total_descent`, stored in the database and shown in
  the "Miscellaneous" statistics panel.
- More FIT attributes on the statistics view (activity main page) under
  "Miscellaneous": recovery time, training effect, creator, VO2max,
  performance conditions, HRV.

**Migration required:** `20200928150400`.

### 2020-09-27

#### Added

- FIT import of "total training effect" (aerobic, already above 0.0) and
  "total anaerobic training effect" (`runalyze_training.fit_anaerobic_training_effect`),
  added to the dataset configuration and the heart-rate statistics view.

**Migration required:** `20200926230800`.

### Before 2020-09

#### Added

- Batch/bulk imports can set/override the sport type.
- Sport types hiking and mountain climbing (new).
- Stored import filename in the title attribute.
- FIT temperature is stored as average value in the temperature attribute.

#### Fixed

- Small bugs preventing the base release from running (missing DB attributes,
  wrong or missing number values, ...).
- FIT imports from MapJack watches/GPX and Garmin FR45/Fenix 6 failing on
  missing heart rates and altitudes: `NULL` values are now filled.

## Upstream releases

A complete list of upstream releases with all minor bugfix versions (vX.Y.*)
can be found on [GitHub](https://github.com/Runalyze/Runalyze/releases) and in
the [RUNALYZE blog](https://blog.runalyze.com/releases/).

* v4.3, [update instructions](https://docs.runalyze.com/en/latest/upgrade/4.x.html), 28.01.2018
* [v4.2](https://blog.runalyze.com/releases/4-2-0/), [update instructions](https://docs.runalyze.com/en/latest/upgrade/4.x.html#upgrade-from-4-1-to-4-2), 12.08.2017: minor release (trend analysis, climb score, glossary)
* [v4.1](https://blog.runalyze.com/releases/4-1-0/), [update instructions](https://docs.runalyze.com/en/latest/upgrade/4.x.html#upgrade-from-4-0-to-4-1), 07.05.2017: minor release (refactored sports configuration, new navigation, retina maps)
* [v4.0](https://blog.runalyze.com/releases/4-0-0/), [update instructions](https://docs.runalyze.com/en/latest/upgrade/4.x.html#upgrade-from-3-2-to-4-0), 12.03.2017: minor release (poster tool, removal of VDOT features)
* [v3.2](https://blog.runalyze.com/releases/3-2-0/), [update instructions](https://docs.runalyze.com/en/latest/upgrade/3.x.html#upgrade-from-3-1-to-3-2), 29.01.2017: minor release (ANOVA tool, geohashline, refactoring)
* [v3.1](https://blog.runalyze.com/allgemein-en/minor-changes-in-runalyze-v3-1/), [update instructions](https://docs.runalyze.com/en/latest/upgrade/3.x.html#upgrade-from-3-0-to-3-1), 04.12.2016: minor release (age grade, heat index, new tools) — requires at least PHP 5.6
* [v3.0](https://blog.runalyze.com/en/allgemein-en/runalyze-v3-0-en/), [update instructions](https://docs.runalyze.com/en/latest/upgrade/3.x.html#upgrade-from-2-6-to-3-0), 28.08.2016: major release (improved core) — requires at least PHP 5.5.9
* [v2.6](https://blog.runalyze.com/en/allgemein-en/runalyze-v2-6-en/), [update instructions](http://docs.runalyze.com/en/latest/upgrade/2.x.html#upgrade-from-2-5-to-2-6), 22.05.2016: minor release (race results, improved weather cache, ...)
* [v2.5](http://blog.runalyze.com/en/allgemein-en/runalyze-v2-5-en/), [update instructions](http://docs.runalyze.com/en/latest/upgrade/2.x.html#upgrade-from-2-4-to-2-5), 12.04.2016: minor release (timezone support, moving average, ...)
* [v2.4](http://blog.runalyze.com/en/allgemein-en/runalyze-v2-4-en/), [update instructions](http://docs.runalyze.com/en/latest/upgrade/2.x.html#upgrade-from-2-3-to-2-4), 25.01.2016: minor release (more weather data, duplicate activity recognition, ...)
* [v2.3](http://blog.runalyze.com/en/allgemein-en/runalyze-v2-3-en/), [update instructions](http://docs.runalyze.com/en/latest/upgrade/2.x.html#upgrade-from-2-2-to-2-3), 11.12.2015: minor release (dataset refactoring, new running dynamics, ...)
* [v2.2](http://blog.runalyze.com/en/allgemein-en/runalyze-v2-2-en/), [update instructions](http://docs.runalyze.com/en/latest/upgrade/2.x.html#upgrade-from-2-1-to-2-2), 28.10.2015: minor release (equipment for all sports, imperial units, ...) — migration from 2.1 requires `refactor-equipment.php`
* [v2.1](http://blog.runalyze.com/en/allgemein-en/runalyze-v2-1-en/), 19.07.2015: minor release (running dynamics, new importers, recovery time, ...)
* [v2.0](http://blog.runalyze.com/allgemein/runalyze-v2-0/), 28.02.2015: first multilingual major release — migration from 1.5 requires `refactor-db.php`
* old versions (German only): [v1.5](http://blog.runalyze.com/allgemein/runalyze-v1-5/) (01.01.2014), [v1.4](http://blog.runalyze.com/allgemein/runalyze-v1-4-fix-fuer-sicherheitsproblem/) (23.08.2013), [v1.3](http://blog.runalyze.com/allgemein/runalyze-v1-3/) (29.07.2013), [v1.2](http://blog.runalyze.com/allgemein/runalyze-v1-2/) (13.11.2012), [v1.1](http://blog.runalyze.com/allgemein/runalyze-v1-1/) (19.07.2012), [v1.0](http://blog.runalyze.com/allgemein/runalyze-v1-0/) (20.01.2012)
