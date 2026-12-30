# Component inventory

This inventory records sources and license evidence for dependencies and data in
this fork. See [the scope of the fork's license](../../LICENSING.md) for what
is **not** covered by the dependency licenses. The inventory is not a grant of
permission to distribute or host the combined application.

## PHP packages

[composer.lock](../../composer.lock) records the exact package versions and
license declarations. The `packages` section covers production dependencies,
including transitive packages; `packages-dev` covers development tools. Composer
installs license files in the packages under `vendor/`. The application's
About page lists the production packages from the lockfile. A missing license
in the lockfile is not an assertion that the package is unlicensed.

These six packages are declared in custom Composer repositories with MIT license
metadata. The license files at the locked revisions provide the evidence:

| Package | Locked version | License evidence |
| --- | --- | --- |
| runalyze/age-grade | v2.2.0 | [MIT](https://github.com/lowtower/Runalyze_age-grade/blob/e1ae8f3e9ad928e3c7a8518a8b6a8c6d5d3cffe8/LICENSE) |
| runalyze/common | v4.4.0 | [MIT](https://github.com/lowtower/Runalyze_common/blob/9db21ecd5efe45def4669b2149a7fe058a954da5/LICENSE) |
| runalyze/devices | v0.5.31 | [MIT](https://github.com/lowtower/Runalyze_devices/blob/84733e5461d80a96fd50bc895bb50121d783ef1e/LICENSE) |
| runalyze/glossary | dev-main | [MIT](https://github.com/lowtower/Runalyze_glossary/blob/9e7bd966405ef630e12d7368ef9ff07d41c6587d/LICENSE.md) |
| runalyze/gpxtrackposter | dev-runalyze | [MIT](https://github.com/lowtower/GpxTrackPoster/blob/289d51e5fe3daccf2f65a3c2f0ba8a6f49b96930/LICENSE) |
| runalyze/translations | dev-main | [MIT](https://github.com/lowtower/Runalyze_translations/blob/3d43a3f2bce201d811ad943d014f58a2b31f76ee/LICENSE) |

## Frontend packages

[package-lock.json](../../package-lock.json) records the complete npm dependency
graph, including development and build tools. Vite generates the two reports
for the distributed frontend assets:

- [Third-party licenses](../../public/build/third-party-licenses.json): bundled
  JavaScript with package versions, license identifiers and available texts.
- [Additional notices](../../public/build/third-party-notices.json): notices
  not included by Vite automatically, including CSS and font packages, ECharts
  notices and packages that state the license in the README.

The About page combines both reports by package name and version. The reports
are not a replacement for the complete npm lockfile. Font Awesome Free 7.3.1
omits the license file in the npm archive. The build includes the
[license file from the tagged release](https://github.com/FortAwesome/Font-Awesome/blob/14c65a3747d0f3b751f15831fc719236aea8729d/LICENSE.txt)
through [the repository copy](../../assets/licenses/fontawesome-free-7.3.1.txt).
Update this file when upgrading the package. Tablesorter uses the
[MIT option](../../assets/licenses/tablesorter-MIT.txt) of its dual license.

The sport and weather icons use a selected set of 24 px
[Material Symbols Rounded](https://github.com/google/material-design-icons/tree/10ecc14790612ca8fd164e3f4ffe9c16fc50d5b7/symbols/web)
from Google, distributed under [Apache-2.0](../../lib/material-symbols-rounded/LICENSE).
The [source record](../../lib/material-symbols-rounded/source.json) pins the
upstream commit and SHA-256 checksums of the unchanged SVGs and license file.
Cross-country skiing uses the existing Font Awesome Free SVG (CC BY 4.0)
because Material Symbols does not have a dedicated Nordic skiing symbol.
The generated notices include both licenses. The old sport identifiers remain
as compatibility aliases for the SVG masks; related sports share a suitable
icon where needed. The Icons8 and Forecast Font files are no longer distributed.

## Retained sources and other executables

| Component | Version or source | License evidence and open points |
| --- | --- | --- |
| Garmin::FIT | [Perl module](../../tools/perl/Garmin/FIT.pm), v0.33 | Module refers to LGPL v2.1 text in the [preceding Garmin-FIT repository](https://github.com/mrihtar/Garmin-FIT). The full referenced license text and the exact source revision of the local copy need verification. |
| FIT decoder | [go.mod](../../tools/fit-decoder/go.mod), muktihari/fit v0.28.8 | [BSD-3-Clause](https://github.com/muktihari/fit/blob/5e474ea9cbc479ed0f03cb76660f1edf29655791/LICENSE). The upstream [README](https://github.com/muktihari/fit/blob/5e474ea9cbc479ed0f03cb76660f1edf29655791/README.md#license) also identifies the Garmin FIT protocol license and [FIT SDK license](https://github.com/muktihari/fit/blob/5e474ea9cbc479ed0f03cb76660f1edf29655791/LICENSE-FIT-SDK). SDK files are described as code-generation/test inputs, not runtime dependencies. The protocol terms require separate review. |
| ttbincnv | [build script](../../tools/ttbincnv/build.sh), ttwatch f449ce6 | [MIT](https://github.com/ryanbinns/ttwatch/blob/f449ce60818454415a4a667b39654f0e5446a6b3/LICENSE.txt). Links against system libcurl and libprotobuf-c; review the versions and their notices in the target environment. |
| GpxTrackPoster | Composer source above, Python package 0.1 | MIT for the poster source; Python dependencies have separate terms below. |

## Python poster dependencies

[poster.lock](../../deploy/docker/python/poster.lock) pins the Python packages
for the Docker poster environment. The following entries are the declarations
in PyPI release metadata for those exact versions, checked on 2026-12-30. These
are not an audit of every source or binary wheel. Package-specific license files,
including notices for bundled native libraries, are the relevant evidence for
an installed distribution.

| Package | Version | Declared license or metadata |
| --- | --- | --- |
| [annotated-types](https://pypi.org/project/annotated-types/0.8.0/) | 0.8.0 | MIT |
| [appdirs](https://pypi.org/project/appdirs/1.4.4/) | 1.4.4 | MIT |
| [arrow](https://pypi.org/project/arrow/1.4.0/) | 1.4.0 | Apache Software License (classifier; version unspecified) |
| [certifi](https://pypi.org/project/certifi/2026.11.20/) | 2026.11.20 | MPL-2.0 |
| [cffi](https://pypi.org/project/cffi/2.1.1/) | 2.1.1 | MIT-0 |
| [charset-normalizer](https://pypi.org/project/charset-normalizer/3.5.3/) | 3.5.3 | MIT |
| [colour](https://pypi.org/project/colour/0.1.5/) | 0.1.5 | BSD 3-Clause License |
| [flatbuffers](https://pypi.org/project/flatbuffers/25.12.19/) | 25.12.19 | Apache 2.0 |
| [flexcache](https://pypi.org/project/flexcache/0.3/) | 0.3 | BSD (variant unspecified) |
| [flexparser](https://pypi.org/project/flexparser/0.4/) | 0.4 | BSD-3-Clause |
| [future](https://pypi.org/project/future/1.0.0/) | 1.0.0 | MIT |
| [geographiclib](https://pypi.org/project/geographiclib/2.1/) | 2.1 | MIT |
| [geopy](https://pypi.org/project/geopy/2.5.0/) | 2.5.0 | MIT |
| [gpxpy](https://pypi.org/project/gpxpy/1.6.2/) | 1.6.2 | Apache License, Version 2.0 |
| [idna](https://pypi.org/project/idna/3.21/) | 3.21 | BSD-3-Clause |
| [numpy](https://pypi.org/project/numpy/2.5.5/) | 2.5.5 | BSD-3-Clause AND 0BSD AND MIT AND Zlib AND CC0-1.0 |
| [pillow](https://pypi.org/project/pillow/13.0.0/) | 13.0.0 | MIT-CMU |
| [pint](https://pypi.org/project/pint/0.26.2/) | 0.26.2 | BSD-3-Clause |
| [platformdirs](https://pypi.org/project/platformdirs/4.14.9/) | 4.14.9 | MIT |
| [polyline](https://pypi.org/project/polyline/2.0.5/) | 2.0.5 | MIT (license text in metadata) |
| [py-staticmaps](https://pypi.org/project/py-staticmaps/0.5.0/) | 0.5.0 | MIT (classifier) |
| [pycparser](https://pypi.org/project/pycparser/3.12/) | 3.12 | BSD-3-Clause |
| [pydantic-core](https://pypi.org/project/pydantic-core/2.50.5/) | 2.50.5 | MIT |
| [pydantic](https://pypi.org/project/pydantic/2.14.4/) | 2.14.4 | MIT |
| [python-dateutil](https://pypi.org/project/python-dateutil/4.0.0/) | 4.0.0 | BSD-3-Clause |
| [python-slugify](https://pypi.org/project/python-slugify/9.2.0/) | 9.2.0 | MIT |
| [pytz](https://pypi.org/project/pytz/2026.6/) | 2026.6 | MIT |
| [requests](https://pypi.org/project/requests/2.34.2/) | 2.34.2 | Apache-2.0 |
| [s2sphere](https://pypi.org/project/s2sphere/0.2.5/) | 0.2.5 | MIT |
| [slugify](https://pypi.org/project/slugify/0.0.1/) | 0.0.1 | UNKNOWN (no license specified) |
| [stravalib](https://pypi.org/project/stravalib/2.6.0/) | 2.6.0 | Apache-2.0 |
| [svgwrite](https://pypi.org/project/svgwrite/1.4.3/) | 1.4.3 | MIT License |
| [text-unidecode](https://pypi.org/project/text-unidecode/1.3/) | 1.3 | Artistic License; GPL and GPLv2+ also listed as classifiers (review license files) |
| [timezonefinder-data](https://pypi.org/project/timezonefinder-data/4.2026.6/) | 4.2026.6 | ODbL 1.0 (database license text in metadata) |
| [timezonefinder](https://pypi.org/project/timezonefinder/9.2.0/) | 9.2.0 | MIT (license text in metadata) |
| [types-requests](https://pypi.org/project/types-requests/2.33.0.20261030/) | 2.33.0.20261030 | Apache-2.0 |
| [typing-extensions](https://pypi.org/project/typing-extensions/4.16.0/) | 4.16.0 | PSF-2.0 |
| [typing-inspection](https://pypi.org/project/typing-inspection/0.4.5/) | 0.4.5 | MIT |
| [tzdata](https://pypi.org/project/tzdata/2026.6/) | 2026.6 | Apache-2.0 |
| [urllib3](https://pypi.org/project/urllib3/2.8.0/) | 2.8.0 | MIT |

In particular, the metadata of `slugify`, `text-unidecode` and `flexcache`
needs confirmation from the actual package license files. The NumPy declaration
covers several licenses. Check the notices in the specific binary wheels used.

## Data, fonts and remote services

- [`data/timezone.sqlite`](../../data/timezone.sqlite) was obtained from the
  original RUNALYZE download server. The exact upstream timezone dataset,
  version and license have not been established. The repository copy is now the
  download fallback; this does not establish a right to redistribute the data.
- [`data/email/disposable-domains.txt`](../../data/email/disposable-domains.txt)
  is obtained from [disposable-email-domains](https://github.com/disposable/disposable-email-domains),
  whose repository declares [MIT](https://github.com/disposable/disposable-email-domains/blob/master/LICENSE).
  The download uses a moving revision; the precise revision of an existing local
  copy is not recorded.
- Maps and elevation data use OpenStreetMap, terrain tiles and optional services.
  The application retains the selected tile provider's attribution and the
  Terrain Tiles credits on the About page. See [Configuration](https://github.com/lowtower/Runalyze/wiki/Configuration)
  for the configured services. Weather providers include OpenWeatherMap, Meteostat
  and Open-Meteo, with Dark Sky retained as a historical data attribution.
  Provider terms and data licenses are distinct from software dependency licenses.
- The installer also requests the Lato font from Google Fonts; the hosted font's
  exact served version is not pinned in this repository.

The operating system, PHP extensions, database, web server, system libraries and
other image packages depend on the target installation. Their licenses are
outside these application-level package lists. Consult the corresponding
package notices for the specific deployment.
