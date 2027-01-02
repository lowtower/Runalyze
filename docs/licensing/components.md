# Component inventory

This inventory records sources and license evidence for dependencies and data in
this fork. See [the scope of the fork's license](../../LICENSING.md) for what
is **not** covered by the dependency licenses. The inventory is not a grant of
permission to distribute or host the combined application.

## Built Docker image

The CI workflow creates the `docker-image-inventory` artifact for pushes to
develop and main and for manual runs, but not for pull requests. It scans the existing full development image
from the Chrome development-setup job by image ID, using
[Syft 1.57.2](https://github.com/anchore/syft/releases/tag/v1.57.2). No additional
image build is required. The artifact is retained for 30 days.

- `sbom.spdx.json`: the SPDX software bill of materials, including detected
  installed package versions and license information.
- `sbom.syft.json`: the native Syft scan, including the image ID, architecture,
  package locations and detected license evidence.
- `license-evidence.zip`: the notice files actually present in the image,
  including Debian package copyright files, common licenses, Python wheel
  notices, Composer package license files, application asset notices and
  decoder toolchain notices. The archive index records the image-relative
  paths, sizes and SHA-256 digests. The collector does not extract image files
  to the runner or start the application.
- `php-runtime.json`: the PHP version and loaded extension versions, including
  extensions not identified as packages by the scanner.
- `license-review.json`: package entries without detected license information
  for further review. The absence of detected metadata is not evidence that
  a package lacks a license.

CI verifies that the scan describes the local image and contains representative
Debian, Composer, Python and Go packages. Required existing notices must be
present. The inventory is evidence for manual review, not a license compliance
verdict. It does not establish redistribution rights or guarantee complete
discovery of statically linked libraries, all license text variants, or
third-party data terms. The scope is the built RUNALYZE development image
on the runner's architecture, not the database, mail, frontend-build or
other separately pulled service images. The scanner is a CI tool; it is
not installed in the application image.

## PHP packages

[composer.lock](../../composer.lock) records the exact package versions and
license declarations. The `packages` section covers production dependencies,
including transitive packages; `packages-dev` covers development tools. Composer
installs license files in the packages under `vendor/`. The application's
About page lists the production packages from the lockfile. A missing license
in the lockfile is not an assertion that the package is unlicensed.

These six packages are declared in custom Composer repositories with license
metadata. The license files at the locked revisions provide the evidence:

| Package | Locked version | License evidence |
| --- | --- | --- |
| runalyze/age-grade | 2025.1.0 | [MIT](https://github.com/lowtower/Runalyze_age-grade/blob/222a8a0388220c6b0ec7a0ebf4d1022151b8cee7/LICENSE), [CC0-1.0 road data](https://github.com/lowtower/Runalyze_age-grade/blob/222a8a0388220c6b0ec7a0ebf4d1022151b8cee7/data/LICENSE-CC0.md), [CC BY 4.0 legacy track data](https://github.com/lowtower/Runalyze_age-grade/blob/222a8a0388220c6b0ec7a0ebf4d1022151b8cee7/data/LICENSE-LEGACY-TRACK.md) |
| runalyze/common | v4.4.0 | [MIT](https://github.com/lowtower/Runalyze_common/blob/9db21ecd5efe45def4669b2149a7fe058a954da5/LICENSE) |
| runalyze/devices | v0.5.31 | [MIT](https://github.com/lowtower/Runalyze_devices/blob/84733e5461d80a96fd50bc895bb50121d783ef1e/LICENSE) |
| runalyze/glossary | dev-main | [MIT](https://github.com/lowtower/Runalyze_glossary/blob/9e7bd966405ef630e12d7368ef9ff07d41c6587d/LICENSE.md) |
| runalyze/gpxtrackposter | dev-runalyze | [MIT](https://github.com/lowtower/GpxTrackPoster/blob/289d51e5fe3daccf2f65a3c2f0ba8a6f49b96930/LICENSE) |
| runalyze/translations | dev-main | [MIT](https://github.com/lowtower/Runalyze_translations/blob/3d43a3f2bce201d811ad943d014f58a2b31f76ee/LICENSE) |

The local Composer version 2025.1.0 pins the 2025 road tables and separate
legacy short-distance reference tables. Road standards cover one mile to
200 km. Track comparisons from 60 m to 3 km use the retained
`v2.2.0` references, including the historic short-distance approximation.
This reference is also used for races shorter than the road range. Longer
track results can be compared with the explicitly identified road data.
Official distances stored to two decimal places are matched to the exact
table distance. Results outside both ranges retain their race data without
an age grade. The 2023 WMA data is not included because redistribution
terms have not been established.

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
Update this file when upgrading the package.

The sport and weather icons use a selected set of 24 px
[Material Symbols Rounded](https://github.com/google/material-design-icons/tree/10ecc14790612ca8fd164e3f4ffe9c16fc50d5b7/symbols/web)
from Google, distributed under [Apache-2.0](../../assets/icons/material-symbols-rounded/LICENSE).
The [source record](../../assets/icons/material-symbols-rounded/source.json) pins the
upstream commit and SHA-256 checksums of the unchanged SVGs and license file.
Cross-country skiing uses the existing Font Awesome Free SVG (CC BY 4.0)
because Material Symbols does not have a dedicated Nordic skiing symbol.
The generated notices include both licenses. The old sport identifiers remain
as compatibility aliases for the SVG masks; related sports share a suitable
icon where needed. The Icons8 and Forecast Font files are no longer distributed.

## Retained sources and other executables

| Component | Version or source | License evidence and open points |
| --- | --- | --- |
| FIT decoder | [go.mod](../../tools/fit-decoder/go.mod), muktihari/fit v0.28.8 | [BSD-3-Clause](https://github.com/muktihari/fit/blob/5e474ea9cbc479ed0f03cb76660f1edf29655791/LICENSE), [repository copy](../../tools/fit-decoder/LICENSE-muktihari-fit.txt). See the separate FIT protocol terms below. |
| ttbincnv | [build script](../../tools/ttbincnv/build.sh), ttwatch f449ce6 | [MIT notice](../../tools/ttbincnv/LICENSE-ttwatch.txt), verified against the pinned source. Retained for native TomTom TTBIN imports. See system library notices below. |
| GpxTrackPoster | Composer source above, Python package 0.1 | MIT for the poster source; Python dependencies have separate terms below. |

### FIT protocol and decoder notices

The Go decoder uses muktihari/fit v0.28.8. The build does not link a separate
Garmin SDK package. The library's [README](https://github.com/muktihari/fit/blob/5e474ea9cbc479ed0f03cb76660f1edf29655791/README.md#license)
states that its upstream Profile.xlsx and official SDK test files are licensed
under the [FIT SDK license](https://github.com/muktihari/fit/blob/5e474ea9cbc479ed0f03cb76660f1edf29655791/LICENSE-FIT-SDK)
and are used for code generation and tests, not as runtime inputs. The
generated profile is part of the Go library. The [Garmin FIT protocol license](https://github.com/garmin/fit-sdk-tools/blob/4d9736ccd104e9df508a6af02eee84cb8387497f/LICENSE.txt)
has separate restrictions, including on redistribution of SDK material and its
derivatives and on licensing Garmin intellectual property under copyleft terms.
The BSD library license alone does not establish that the protocol or SDK
terms permit redistribution of the combined application. This remains an
open point for the maintainer to review with the rights holder.

The development image carries the library license and Go toolchain license
and patents notice in `/usr/local/share/doc/runalyze/fit-decoder/`. For binary
distributions, retain the corresponding notices for the Go version used.

The former Perl reader was based on fittorunalyze by Hannes Christiansen (2014)
and Garmin::FIT v0.33 by Kiyokazu SUTO. The historical module references
[LGPL 2.1](https://github.com/mrihtar/Garmin-FIT/blob/f6ecc545ffb18a1ac3047ec9803000a4a010c8da/LICENSE_LGPL_v2.1.txt).
Its local copy differed from [upstream v0.33](https://github.com/mrihtar/Garmin-FIT/blob/f6ecc545ffb18a1ac3047ec9803000a4a010c8da/Garmin/FIT.pm);
the exact base revision remains unverified. Those files are no longer
distributed in the current source tree. Historical revisions retain
their attribution.

### TomTom TTBIN converter

[`ttbincnv`](https://github.com/ryanbinns/ttwatch/tree/f449ce60818454415a4a667b39654f0e5446a6b3)
reads TomTom watch files and converts them to TCX. It is still required for
native `.ttbin` uploads, including treadmill activities without GPS, lap and heart
rate data. The available alternatives were not shown to preserve both existing
import fixtures without adding a separate runtime or service. Runalyze passes
`-t -E` to disable the converter's external elevation requests.

The [MIT license](../../tools/ttbincnv/LICENSE-ttwatch.txt) is identical to
`LICENSE.txt` at the pinned ttwatch revision (SHA-256
`f0ac75e6f6229e9688d5e918b5478d92c22bc8f603a86c1d9dbb4df22d7c5184`).
The build verifies this notice and the development image installs it next to
the system-library version record in `/usr/local/share/doc/runalyze/ttbincnv/`.
On Debian 13, the compiled converter directly links to `libcurl.so.4`,
`libprotobuf-c.so.1`, `libm.so.6` and `libc.so.6`. The Debian `libcurl4t64`
package declares curl and additional component licenses; `libprotobuf-c1`
1.5.1-1 declares BSD-2-Clause for the runtime, with separate notices for
other files. libc/libm are supplied by glibc. USB headers are required for
compilation but libusb is not linked by this converter. Keep the specific
installed package notices under `/usr/share/doc/` (including transitive
libraries) and consult them for redistribution. The Docker image records
the installed versions of `libc6`, `libcurl4t64` and `libprotobuf-c1`.

## Python poster dependencies

[poster.lock](../../deploy/docker/python/poster.lock) and
[poster-bootstrap.lock](../../deploy/docker/python/poster-bootstrap.lock)
pin PyPI package versions and the SHA-256 hashes of the selected archives
for the Docker and LAMP poster environments (CPython 3.13 and 3.14, Linux
amd64 and arm64). CFFI and pycparser are installed with the bootstrap tools
because the hash-pinned timezonefinder source may need them on ARM64,
where no wheel is published. Only the exact approved source archive and
wheels can be installed. The build does not use pip's isolated download
of additional build dependencies. It removes setuptools, wheel and
packaging after installation. Python build tools and their licenses are:
[pip 26.3](https://pypi.org/project/pip/26.3/) (MIT),
[setuptools 84.2.1](https://pypi.org/project/setuptools/84.2.1/) (MIT),
[wheel 0.48.0](https://pypi.org/project/wheel/0.48.0/) (MIT), and
[packaging 26.4](https://pypi.org/project/packaging/26.4/) (Apache-2.0 OR BSD-2-Clause).
The version-specific PyPI license declarations and license files in the exact
wheels were checked; the pip installer remains in the virtual environment.
The pinned [timezonefinder 9.2.0 source archive](https://pypi.org/project/timezonefinder/9.2.0/#files)
contains its MIT notice and is verified against the SHA-256 digest in the
runtime lock. The separate timezonefinder-data license still applies.

When updating a package, review its release and license changes. Select the
non-yanked wheels compatible with the supported platforms and add the SHA-256
digests from the exact PyPI release. Download and hash the selected files
before updating a lock. Keep source archives out of the locks unless they are
required and their build dependencies and license have been verified.
Do not replace an unavailable archive with an unpinned source install.

The existing [py-staticmaps fork](https://github.com/lowtower/py-staticmaps)
is pinned in [poster-sources.lock](../../deploy/docker/python/poster-sources.lock) to [commit `be463a0f9955a9f21938eff1cf4a119366ed9703`](https://github.com/lowtower/py-staticmaps/commit/be463a0f9955a9f21938eff1cf4a119366ed9703).
GpxTrackPoster comes from the lowtower/GpxTrackPoster Git commit pinned in
`composer.lock` and uses the fork's additional map rendering functions,
including `Bounds`. Both source packages are built separately without
installing dependencies from the package index. The py-staticmaps fork removes
both slugify requirements and uses SHA-256 of the UTF-8 tile provider name for
cache directory names. The resulting package
version is `0.5.0+runalyze.1`; the [MIT notice](https://github.com/lowtower/py-staticmaps/blob/be463a0f9955a9f21938eff1cf4a119366ed9703/LICENSE)
is unchanged. The following entries are the declarations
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
| [flexcache](https://pypi.org/project/flexcache/0.3/) | 0.3 | BSD-3-Clause (verified wheel) |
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
| [py-staticmaps](https://github.com/lowtower/py-staticmaps/tree/be463a0f9955a9f21938eff1cf4a119366ed9703) | 0.5.0+runalyze.1 | MIT (pinned fork source and notice) |
| [pycparser](https://pypi.org/project/pycparser/3.12/) | 3.12 | BSD-3-Clause |
| [pydantic-core](https://pypi.org/project/pydantic-core/2.50.5/) | 2.50.5 | MIT |
| [pydantic](https://pypi.org/project/pydantic/2.14.4/) | 2.14.4 | MIT |
| [python-dateutil](https://pypi.org/project/python-dateutil/4.0.0/) | 4.0.0 | BSD-3-Clause |
| [pytz](https://pypi.org/project/pytz/2026.6/) | 2026.6 | MIT |
| [requests](https://pypi.org/project/requests/2.34.2/) | 2.34.2 | Apache-2.0 |
| [s2sphere](https://pypi.org/project/s2sphere/0.2.5/) | 0.2.5 | MIT |
| [stravalib](https://pypi.org/project/stravalib/2.6.0/) | 2.6.0 | Apache-2.0 |
| [svgwrite](https://pypi.org/project/svgwrite/1.4.3/) | 1.4.3 | MIT License |
| [timezonefinder-data](https://pypi.org/project/timezonefinder-data/4.2026.6/) | 4.2026.6 | ODbL 1.0 (database license text in metadata) |
| [timezonefinder](https://pypi.org/project/timezonefinder/9.2.0/) | 9.2.0 | MIT (license text in metadata) |
| [types-requests](https://pypi.org/project/types-requests/2.33.0.20261030/) | 2.33.0.20261030 | Apache-2.0 |
| [typing-extensions](https://pypi.org/project/typing-extensions/4.16.0/) | 4.16.0 | PSF-2.0 |
| [typing-inspection](https://pypi.org/project/typing-inspection/0.4.5/) | 0.4.5 | MIT |
| [tzdata](https://pypi.org/project/tzdata/2026.6/) | 2026.6 | Apache-2.0 |
| [urllib3](https://pypi.org/project/urllib3/2.8.0/) | 2.8.0 | MIT |

### Verified distribution files

For the files below, the SHA-256 digest matched the digest published by PyPI
for the exact release. These checks cover only the named archives. The table
above reports metadata, which can be less specific than the license files.

| Archive | License file in archive | Evidence |
| --- | --- | --- |
| [arrow-1.4.0-py3-none-any.whl](https://files.pythonhosted.org/packages/ed/c9/d7977eaacb9df673210491da99e6a247e93df98c715fc43fd136ce1d3d33/arrow-1.4.0-py3-none-any.whl#sha256=749f0769958ebdc79c173ff0b0670d59051a535fa26e8eba02953dc19eb43205) | `arrow-1.4.0.dist-info/licenses/LICENSE` | Apache-2.0 |
| [flexcache-0.3-py3-none-any.whl](https://files.pythonhosted.org/packages/27/cd/c883e1a7c447479d6e13985565080e3fea88ab5a107c21684c813dba1875/flexcache-0.3-py3-none-any.whl#sha256=d43c9fea82336af6e0115e308d9d33a185390b8346a017564611f1466dcd2e32) | `flexcache-0.3.dist-info/LICENSE` | BSD-3-Clause |
| [polyline-2.0.5-py3-none-any.whl](https://files.pythonhosted.org/packages/48/40/2440f2e5dc845fc6b980c8c1b956f8bb19ffa8454bd2fef86fae93b7ef90/polyline-2.0.5-py3-none-any.whl#sha256=dc3f4dbd83bbd7b2e6aec3d2980757f262c300fb739d68d43984da663d72bcc9) | `polyline-2.0.5.dist-info/licenses/LICENSE` | MIT |
| [py_staticmaps-0.5.0.tar.gz](https://files.pythonhosted.org/packages/ae/ec/bebf8868b28c0add54e85c791264a84b18c142a4c872d7da18bc5ef4334b/py_staticmaps-0.5.0.tar.gz#sha256=ea4790ed09442c0404aa4fadd43037adf96b7401c34ab5dec14eb3d47a14cc0d) | `py_staticmaps-0.5.0/LICENSE` | MIT; previous PyPI release |
| [text_unidecode-1.3-py2.py3-none-any.whl](https://files.pythonhosted.org/packages/a6/a5/c0b6468d3824fe3fde30dbb5e1f687b291608f9473681bbf7dabbf5a87d7/text_unidecode-1.3-py2.py3-none-any.whl#sha256=1311f10e8b895935241623731c2ba64f4c455287888b18189350b67134a822e8) | `text_unidecode-1.3.dist-info/LICENSE.txt` | Artistic License or GPL options (GPL or GPLv2+ as written in the file); removed from current runtime |
| [slugify-0.0.1.tar.gz](https://files.pythonhosted.org/packages/7b/89/fbb7391d777b60c82d4e1376bb181b98e75adf506b3f7ffe837eca64570b/slugify-0.0.1.tar.gz#sha256=c5703cc11c1a6947536f3ce8bb306766b8bb5a84a53717f5a703ce0f18235e4c) | None found | No license file in this source archive. This is a separate package from `python-slugify`; both packages are removed from the current runtime. |

To compare a local archive, run `sha256sum FILE` and compare its output with
the `sha256` fragment of the archive link. The two removed archives are shown
for historical attribution only. `python-slugify` and its `text-unidecode`
dependency are no longer installed by a fresh poster installation.

### Native wheels (CPython 3.13, Linux amd64)

The following six wheels were downloaded from PyPI, verified against the
published SHA-256 digests, and compared byte-for-byte with the installed
native libraries and license files. These are the wheel selections in the
checked Python 3.13 environment; different platforms and Python versions may
select different files. Keep the installed `.dist-info` license files intact.

| Archive | License file in archive | Evidence |
| --- | --- | --- |
| [cffi-2.1.1-cp313-cp313-manylinux2014_x86_64.manylinux_2_17_x86_64.whl](https://files.pythonhosted.org/packages/95/95/86342356ff5953b3fb06f7ef7c5bee212d45e770abc7218d451b9148313c/cffi-2.1.1-cp313-cp313-manylinux2014_x86_64.manylinux_2_17_x86_64.whl#sha256=a931079504ecc49efed7744c476a5c343a92fabf66dec2db95edb1b2fdc770e2) | `cffi-2.1.1.dist-info/licenses/LICENSE` | MIT-0 |
| [charset_normalizer-3.5.3-cp313-cp313-manylinux1_x86_64.manylinux_2_28_x86_64.manylinux_2_5_x86_64.whl](https://files.pythonhosted.org/packages/21/59/0a22abdaa8c34c1daa886001c3f238e9b09dbaeaa75febf7f8f203520774/charset_normalizer-3.5.3-cp313-cp313-manylinux1_x86_64.manylinux_2_28_x86_64.manylinux_2_5_x86_64.whl#sha256=656b9744bac4493561d28b56d7d646afd7a8471254ef7004d849aa8368020037) | `charset_normalizer-3.5.3.dist-info/licenses/LICENSE` | MIT |
| [numpy-2.5.5-cp313-cp313-manylinux_2_27_x86_64.manylinux_2_28_x86_64.whl](https://files.pythonhosted.org/packages/40/d6/68dd5a83914bbcaf32b3165993f7955979916708cb0156d1e28231e18803/numpy-2.5.5-cp313-cp313-manylinux_2_27_x86_64.manylinux_2_28_x86_64.whl#sha256=824025655df929268bfe6b47ed91a00d14209a6f760847cf150be446829e1ce4) | `numpy-2.5.5.dist-info/licenses/LICENSE.txt` | NumPy and bundled library notices (see below) |
| [pillow-13.0.0-cp313-cp313-manylinux_2_27_x86_64.manylinux_2_28_x86_64.whl](https://files.pythonhosted.org/packages/ef/fe/f5cdaa2d1c4086e757430f368c271a58ee29cfe7378e7ae7b9d964015c25/pillow-13.0.0-cp313-cp313-manylinux_2_27_x86_64.manylinux_2_28_x86_64.whl#sha256=5f56499c1a74d2b862beb0c33b8016f99d095858455df9d21583bbbc1c15b582) | `pillow-13.0.0.dist-info/licenses/LICENSE` | MIT-CMU plus bundled library notices (see below) |
| [pydantic_core-2.50.5-cp313-cp313-manylinux2014_x86_64.manylinux_2_17_x86_64.whl](https://files.pythonhosted.org/packages/13/c2/62015187d0e986dafc530ea4df390fce3d3379c744959148806668d40ab9/pydantic_core-2.50.5-cp313-cp313-manylinux2014_x86_64.manylinux_2_17_x86_64.whl#sha256=cbfde3ad127786f1dea1a6cd89a5eb824a16203f24743ad2b4e07506f43bc844) | `pydantic_core-2.50.5.dist-info/licenses/LICENSE` | MIT |
| [timezonefinder-9.2.0-cp312-abi3-manylinux1_x86_64.manylinux_2_28_x86_64.manylinux_2_5_x86_64.whl](https://files.pythonhosted.org/packages/23/b2/9a8de20e3e8075a8f843c3be7edb8b409a06ebef1ed74306a73233674446/timezonefinder-9.2.0-cp312-abi3-manylinux1_x86_64.manylinux_2_28_x86_64.manylinux_2_5_x86_64.whl#sha256=3da2fbb3dffc40f75291fabb471acf12e3bd7e179c0f25fdd4a4b8d6810135a9) | `timezonefinder-9.2.0.dist-info/licenses/LICENSE` | MIT; separate timezonefinder-data database license |

The NumPy wheel includes OpenBLAS (BSD-3-Clause), LAPACK (BSD-3-Clause-Open-MPI)
and GCC's libgfortran runtime (GPL-3.0-or-later with the GCC Runtime Library
Exception 3.1). Its license directory also contains notices for individual
NumPy sources and the full relevant GPL and exception texts. The Pillow wheel
contains notices for Brotli, FreeType, HarfBuzz, Little CMS, libavif, libjpeg,
liblzma, libpng, libtiff, libwebp, OpenJPEG, Xau, XCB, zlib and Zstandard.
For FreeType, use the FreeType License option. Pillow reports FreeType
2.14.3 in this wheel. Portions of this software are copyright © 2026 The
[FreeType Project](https://freetype.org/). All rights reserved. The wheel's
license file contains the notices and alternatives. Redistribution of native libraries requires applying their
own terms; a package's top-level license does not cover every bundled library.
The `timezonefinder-data` package has a separate ODbL database license. This is
not the application's `data/timezone.sqlite` database.

Pillow 13.0.0 remains the latest stable release as of 2026-12-30. Its
[ImageMath advisory](https://github.com/advisories/GHSA-rr9w-vmjp-9cg9)
remains tracked in [#448](https://github.com/lowtower/Runalyze/issues/448).

## Data, fonts and remote services

- The [timezone index](../../tools/timezone/README.md) is a derived database
  under [ODbL 1.0](https://opendatacommons.org/licenses/odbl/1-0/).
  [Timezone Boundary Builder 2026f](https://github.com/evansiroky/timezone-boundary-builder/releases/tag/2026f)
  uses data © [OpenStreetMap contributors](https://www.openstreetmap.org/copyright).
  The build instructions include the source checksum and conversion procedure.
  The previous RUNALYZE database had no verified source license and is no longer
  distributed with this revision.
- The place index `data/places.sqlite` is created on the server from
  [`cities500.zip`](https://download.geonames.org/export/dump/) of
  [GeoNames](https://www.geonames.org/) under
  [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). It contains only the
  names and coordinates, without abandoned and historical places. City districts
  get the name of their municipality. It is not part of the repository. The help
  page credits GeoNames with the license and these changes, as CC BY 4.0 requires.
- [`data/email/disposable-domains.txt`](../../data/email/disposable-domains.txt)
  comes from [disposable-email-domains](https://github.com/disposable/disposable-email-domains).
  Its exact upstream commit and SHA-256 are recorded in the accompanying
  [source record](../../data/email/disposable-domains.source.json). The exact
  [MIT notice](../../data/email/LICENSE-disposable-domains.txt) is retained.
  The Composer download script resolves the latest upstream revision, compares
  the expected Git blob and license notice with the downloaded and installed
  files, validates the list, and records the resulting SHA-256. A changed
  upstream license requires review. A workflow proposes an update every week, and
  LAMP servers download their own copy to `var/email` every week. The source repository aggregates domain
  data; upstream attribution and source-specific terms still matter.
- The [external data-provider inventory](data-providers.md) records current
  endpoints, provider terms, attribution, optional credentials and retired map
  integrations. Access to hosted services has separate terms from software
  dependency licenses.
- The installer uses the same locally built Archivo Variable fonts as the
  application UI (`@fontsource-variable/archivo` 6.0.1, SIL OFL 1.1).
  It no longer requests Lato from Google Fonts. The existing frontend notice
  includes the font license.

The operating system, PHP extensions, database, web server, system libraries and
other image packages depend on the target installation. Their licenses are
outside these application-level package lists. Consult the corresponding
package notices for the specific deployment.
