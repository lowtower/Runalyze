<?php

declare(strict_types=1);

use App\Services\Import\PolygonLookup;

require __DIR__ . '/../../src/Services/Import/PolygonLookup.php';

$index = new SQLite3($argv[1], SQLITE3_OPEN_READONLY);
$lookup = new PolygonLookup($index);
$reference = new SQLite3($argv[2], SQLITE3_OPEN_READONLY);
$legacy = new SQLite3($argv[3], SQLITE3_OPEN_READONLY);
foreach ([$reference, $legacy] as $db) {
    $db->enableExceptions(true);
    $db->loadExtension('mod_spatialite.so');
}

$points = [[13.41, 52.52], [-122.420706, 37.776685], [0, 0], [85.324, 27.717], [138.6, -34.93]];
mt_srand(922);
for ($i = 0; $i < 300; ++$i) {
    $points[] = [mt_rand(-180000000, 180000000) / 1e6, mt_rand(-90000000, 90000000) / 1e6];
}

$groups = ['sample' => count($points)];
foreach (glob(__DIR__ . '/../../tests/testfiles/{gpx/*.gpx,tcx/*.tcx}', GLOB_BRACE) as $path) {
    $source = file_get_contents($path);
    if (preg_match('/<(?:trkpt|rtept) [^>]*lat="([-0-9.]+)"[^>]*lon="([-0-9.]+)"/', $source, $matches)
        || preg_match('/<LatitudeDegrees>([-0-9.]+).*?<LongitudeDegrees>([-0-9.]+)/s', $source, $matches)) {
        $points[] = [(float) $matches[2], (float) $matches[1]];
    }
}
$groups['fixtures'] = count($points);
$vertices = $reference->query('SELECT ST_X(p), ST_Y(p) FROM
    (SELECT ST_PointN(ST_ExteriorRing(geometry), 1) AS p FROM tz_world WHERE ogc_fid % 5 = 0)');
while ($vertex = $vertices->fetchArray(SQLITE3_NUM)) {
    [$x, $y] = $vertex;
    $points[] = [$x, $y];
    $points[] = [$x + 0.00001, $y];
    $points[] = [$x - 0.00001, $y];
}

$groups['boundary'] = count($points);
$differences = [];
$measurements = [];
$errors = $changes = 0;
foreach ($points as $key => [$x, $y]) {
    $start = hrtime(true);
    $zones = $lookup->zones($x, $y);
    $measurements['PHP'][] = hrtime(true) - $start;

    $start = hrtime(true);
    $old = $legacy->querySingle("SELECT tzid FROM tz_world WHERE ST_Contains(geometry, MakePoint($x, $y))");
    $measurements['legacy'][] = hrtime(true) - $start;

    $start = hrtime(true);
    $result = $reference->query("SELECT DISTINCT tzid FROM tz_world
        WHERE ROWID IN (SELECT pkid FROM idx_tz_world_geometry
            WHERE xmin <= $x AND xmax >= $x AND ymin <= $y AND ymax >= $y)
        AND ST_Contains(geometry, MakePoint($x, $y, 4326)) ORDER BY tzid");
    $expected = [];
    while ($row = $result->fetchArray(SQLITE3_NUM)) {
        $expected[] = $row[0];
    }
    $measurements['indexed reference'][] = hrtime(true) - $start;
    if ($zones !== $expected && ++$errors <= 5) {
        echo json_encode([$x, $y, $zones, $expected]), PHP_EOL;
    }
    if (($zones[0] ?? null) !== $old) {
        ++$changes;
        $group = $key < $groups['sample'] ? 'sample' : ($key < $groups['fixtures'] ? 'fixtures' : 'boundary');
        $kind = $old === null ? 'new coverage' : ($zones === [] ? 'no longer covered' : 'different zone');
        $differences[$group][$kind] = ($differences[$group][$kind] ?? 0) + 1;
        if ($group === 'fixtures') {
            echo json_encode([$key, $old, $zones]), PHP_EOL;
        }
    }
}
echo json_encode([$groups, $differences]), PHP_EOL;
foreach ($measurements as $name => $times) {
    sort($times);
    $n = count($times);
    printf("%s n=%d median=%.3f ms p95=%.3f ms\n", $name, $n, $times[intdiv($n, 2)] / 1e6, $times[(int) ($n * 0.95)] / 1e6);
}
echo "Reference mismatches: $errors. Legacy differences: $changes.\n";
exit((int) ($errors > 0));
