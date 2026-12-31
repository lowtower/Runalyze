# Offline timezone lookup

Run `php bin/download-data.php timezone` after installing Composer dependencies.
The command keeps a validated current index. It downloads the archive over
HTTPS when necessary and replaces the old file only after validation.
Python 3.11+ with its standard library and SQLite R*Tree is needed at build
time. Activity imports use PHP SQLite3 with R*Tree and no external processes.
No coordinates leave the server.

## Data and attribution

The source is the [2026f comprehensive land dataset](https://github.com/evansiroky/timezone-boundary-builder/releases/tag/2026f)
from Timezone Boundary Builder, © [OpenStreetMap contributors](https://www.openstreetmap.org/copyright).
The source and derived index are available under the
[Open Database License 1.0](https://opendatacommons.org/licenses/odbl/1-0/).
Keep the attribution and license with redistributed databases. If you publicly
use the derived database, offer recipients the machine-readable database or
the complete alterations and method of creating it under the ODbL.
Keep the matching source reference and builder available.

To build offline, transfer the archive to the target first. From the project root:

```sh
curl -fLO https://github.com/evansiroky/timezone-boundary-builder/releases/download/2026f/timezones.geojson.zip
echo '2d160501c844d382233f30b0cd0db2533fe17f93a118a3d38959fe73e3ac20c3  timezones.geojson.zip' | sha256sum -c -
python3 -I tools/timezone/build.py timezones.geojson.zip data/timezone.sqlite
```

The builder checks the digest before extraction. It stores all 419 features
and 1,217 polygons without simplification. It verifies the round trip of every
coordinate through integer microdegrees. The index takes about 82 MiB.
Archive, previous index and temporary output can coexist during an update.
SQLite file bytes may vary with the SQLite version.

The R*Tree selects blocks of up to 128 consecutive segments that could cross
an eastward ray. PHP counts crossings by polygon, including holes. Exact edges
and uncovered water can leave a lookup without a result. Then the application
leaves the offset unset. Where zones overlap, such as in areas claimed by two
countries, it sets the offset only if all zones have the same offset at the
time of the activity. In Xinjiang, the data contains Asia/Shanghai and
Asia/Urumqi, and the application uses the official Asia/Shanghai. Existing
offsets are preserved. PHP applies the time rules for the activity date to the zone
at its start location. The map describes current boundaries, not all past
territorial changes.

## Compare with SpatiaLite

Only the optional reference benchmark requires GDAL with SpatiaLite support
and the SQLite extension. Use a temporary directory for the databases.
The old database is for a local comparison only. Do not redistribute it.

```sh
tmp=$(mktemp -d)
git show 5f016955ce108df686eb6cd4307445472571ff4d:data/timezone.sqlite > "$tmp/old.sqlite"
unzip -p timezones.geojson.zip combined.json > "$tmp/combined.json"
ogr2ogr -f SQLite -dsco SPATIALITE=YES -lco GEOMETRY_NAME=geometry -nln tz_world -explodecollections -nlt POLYGON "$tmp/ref.sqlite" "$tmp/combined.json"
php -d sqlite3.extension_dir="/usr/lib/$(uname -m)-linux-gnu" tools/timezone/compare.php data/timezone.sqlite "$tmp/ref.sqlite" "$tmp/old.sqlite"
```

The benchmark compares all matching zone IDs with indexed SpatiaLite on
identical geometry. It reports differences from the previous data separately.
The sample deliberately overrepresents boundaries. These differences do not
measure real-world error rates. Times cover lookups, excluding database setup,
index creation and the rest of the import.

For a new release, update the source pins in the builder and PolygonLookup,
check feature count and precision, update notices and repeat the comparison.
