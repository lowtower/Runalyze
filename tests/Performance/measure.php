<?php

declare(strict_types=1);

use Doctrine\DBAL\DriverManager;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackChartData;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\ActivityView;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackup;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackupAnalyzer;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\FitConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\TtbinConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\FileImporter;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

/**
 * @param Closure(): int $operation
 */
function measureRunalyzeWorkload(string $name, Closure $operation): void
{
    gc_collect_cycles();
    $baseline = memory_get_usage();
    memory_reset_peak_usage();
    $start = hrtime(true);
    $count = $operation();
    $elapsed = hrtime(true) - $start;
    $peak = memory_get_peak_usage() - $baseline;

    printf("Runalyze measurement %s count=%d elapsed_ms=%.3f peak_delta_bytes=%d\n", $name, $count, $elapsed / 1e6, $peak);
}

$filesystem = new Filesystem();
$directory = sys_get_temp_dir() . '/runalyze-measure-' . bin2hex(random_bytes(12));
$filesystem->mkdir($directory, 0700);

try {
    $db = DriverManager::getConnection([
        'driver' => 'pdo_sqlite',
        'memory' => true,
    ]);
    foreach (JsonBackup::TABLES as $table) {
        $db->executeStatement('CREATE TABLE fixture_' . $table . ' (id INTEGER PRIMARY KEY, accountid INTEGER, pluginid INTEGER, equipment_typeid INTEGER, equipment_id INTEGER, equipmentid INTEGER, tagid INTEGER, data TEXT)');
    }

    $payload = implode('|', range(1, 1000));
    $insert = $db->prepare('INSERT INTO fixture_trackdata (accountid, data) VALUES (1, ?)');
    $insert->bindValue(1, $payload);
    for ($i = 0; $i < 1000; ++$i) {
        $insert->executeStatement();
    }

    $archive = $directory . '/backup.json.gz';
    measureRunalyzeWorkload('json-export-bytes', static function () use ($archive, $db): int {
        new JsonBackup($archive, 1, $db, 'fixture_', '3.2.0')->run();

        return (int) filesize($archive);
    });

    measureRunalyzeWorkload('json-preview-rows', static function () use ($archive): int {
        $preview = new JsonBackupAnalyzer($archive, '3.2.0');
        if (! $preview->fileIsOkay() || $preview->count('runalyze_trackdata') !== 1000) {
            throw new RuntimeException('Unexpected JSON backup contents.');
        }

        return $preview->count('runalyze_trackdata');
    });

    $fit = $directory . '/sessions.fit';
    $filesystem->copy(__DIR__ . '/../testfiles/fit/Multisession.fit', $fit);
    $importer = new FileImporter(
        new FitConverter('/usr/bin/perl', dirname(__DIR__, 2) . '/call/perl/fittorunalyze.pl'),
        new TtbinConverter('')
    );
    measureRunalyzeWorkload('fit-sessions', static function () use ($fit, $importer): int {
        $sessions = $importer->importSingleFile($fit)->getTotalNumberOfActivities();
        if ($sessions !== 2) {
            throw new RuntimeException('Unexpected FIT session count.');
        }

        return $sessions;
    });

    $translator = new FakeTranslator();
    $settings = new ActivityView($translator, [
        'TRAINING_PLOT_PRECISION' => '200points',
        'TRAINING_PLOT_XAXIS_TIME' => 'true',
    ]);

    measureRunalyzeWorkload('track-chart-points', static function () use ($translator, $settings): int {
        $track = new TrackSeries([
            TrackSeries::TIME => range(0, 35999),
            TrackSeries::TEMPERATURE => array_fill(0, 36000, 12.5),
        ]);
        $points = new TrackChartData($translator)->points(new DataCollector($track, TrackSeries::TEMPERATURE, $settings));
        $chart = new ChartDefinition('temperature', 800, 300, [], [[]], [
            [
                'name' => 'temperature',
                'data' => $points,
            ],
        ]);
        $decoded = json_decode($chart->templateData()['specification'], true, flags: JSON_THROW_ON_ERROR);
        if (count($points) !== 200 || $decoded['series'][0]['data'] !== $points) {
            throw new RuntimeException('Chart points changed during serialization.');
        }

        $previous = -1;
        foreach ($points as [$time, $temperature]) {
            if ($time <= $previous || $temperature !== 12.5) {
                throw new RuntimeException('Unexpected time order or temperature after sampling.');
            }

            $previous = $time;
        }

        return count($points);
    });
} finally {
    $filesystem->remove($directory);
}
