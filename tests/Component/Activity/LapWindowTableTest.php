<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity;

use App\Component\Activity\AccountActivityViewSettings;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Data\SwimSeries;
use App\Component\Activity\Laps\Lap;
use App\Component\Activity\Laps\LapIntensity;
use App\Component\Activity\Laps\Laps;
use App\Component\Activity\LapWindowTable;
use App\Component\Activity\Round\RoundCollection;
use App\Component\Activity\Value\Duration;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Sport\InternalSport;
use App\Component\Unit\PaceUnit;
use App\Services\Import\Parser\FitWorkoutStep;
use App\Tests\Fake\FakeTranslator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;

#[CoversClass(LapWindowTable::class)]
#[Group('default')]
final class LapWindowTableTest extends KernelTestCase
{
    use RendersPagesTrait;

    public function testAdditionalMeasurementsAreRenderedWithTheirLabels(): void
    {
        $translator = new FakeTranslator();
        $settings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator));
        $lap = new Lap(300.0, 1.0, $translator, $settings);
        $lap->setAdditionalValues([
            ActivityDetails::CADENCE => 170,
            ActivityDetails::GROUNDCONTACT => 200,
            ActivityDetails::GROUNDCONTACT_BALANCE => 50,
            ActivityDetails::VERTICAL_OSCILLATION => 100,
            ActivityDetails::VERTICAL_RATIO => 10,
            ActivityDetails::STRIDE_LENGTH => 98,
            ActivityDetails::VO2MAX => 45.0,
            ActivityDetails::POWER => 230,
            SwimSeries::STROKE => 20.5,
            ActivityDetails::TOTAL_STROKES => 100,
            SwimSeries::SWOLF => 40,
            SwimSeries::SWOLFCYCLES => 2,
            'lanes' => 4,
            'unknown' => 1,
        ]);
        $restLap = new Lap(60.0, 0.1, $translator, $settings, LapIntensity::Rest);
        $laps = new Laps($translator, $settings);
        $laps->add($lap);
        $laps->add($restLap);
        $table = new LapWindowTable(
            $laps,
            new Duration(),
            0.0,
            PaceUnit::SecondsPerKilometer,
            InternalSport::Running,
            $translator
        );

        $table->setAverage(300);

        $page = $this->render($table);
        $html = $page->filter('thead')->html();

        $this->assertStringContainsString('Cadence', $html);
        $this->assertStringContainsString('Ground contact time', $html);
        $this->assertStringContainsString('Ground contact balance', $html);
        $this->assertStringContainsString('Vertical oscillation', $html);
        $this->assertStringContainsString('Vertical ratio', $html);
        $this->assertStringContainsString('Stride length', $html);
        $this->assertStringContainsString('VO<sub>2</sub>max', $html);
        $this->assertStringContainsString('Total strokes', $html);
        $this->assertStringContainsString('Swolf', $html);
        $this->assertStringContainsString('SWOLFcycles', $html);
        $this->assertContains('20.5', $this->cellTexts($page));
        $this->assertCount(1, $page->filter('td[colspan="14"]'));
    }

    public function testColumnsDeclareNativeSorting(): void
    {
        $table = $this->createTable('W1.000|5:00');
        $page = $this->renderPage('activity/tool/laps_table.html.twig', $table->templateData('pace'));
        $this->assertCount(0, $page->filter('[data-runalyze-tablesorter], th[data-sorter]'));
        $this->assertSame('Pace', $page->filter('th[aria-sort=ascending]')->text());
        $this->assertSame(
            ['number', 'type', 'distance', 'time', 'lapDistance', 'duration', 'pace', 'averageHeartRate', 'maxHeartRate', null],
            array_column($table->templateData()['columns'], 'field')
        );
    }

    /**
     * @param list<string> $expected
     */
    #[TestWith(['default', true, ['1.', '(1.)', '2.', '3.']])]
    #[TestWith(['number', true, ['1.', '2.', '3.', '(1.)']])]
    #[TestWith(['number', false, ['(1.)', '3.', '2.', '1.']])]
    #[TestWith(['type', true, ['2.', '3.', '(1.)', '1.']])]
    #[TestWith(['distance', false, ['3.', '2.', '(1.)', '1.']])]
    #[TestWith(['time', true, ['1.', '(1.)', '2.', '3.']])]
    #[TestWith(['lapDistance', true, ['(1.)', '2.', '3.', '1.']])]
    #[TestWith(['lapDistance', false, ['1.', '3.', '2.', '(1.)']])]
    #[TestWith(['duration', true, ['(1.)', '2.', '3.', '1.']])]
    #[TestWith(['timeDifference', false, ['(1.)', '2.', '3.', '1.']])]
    #[TestWith(['pace', true, ['1.', '(1.)', '2.', '3.']])]
    #[TestWith(['paceDifference', true, ['3.', '2.', '(1.)', '1.']])]
    #[TestWith(['averageHeartRate', true, ['2.', '1.', '3.', '(1.)']])]
    #[TestWith(['maxHeartRate', false, ['1.', '3.', '2.', '(1.)']])]
    #[TestWith(['measurement-0', true, ['2.', '3.', '1.', '(1.)']])]
    #[TestWith(['measurement-0', false, ['1.', '2.', '3.', '(1.)']])]
    #[TestWith(['workout-0', true, ['2.', '1.', '3.', '(1.)']])]
    #[TestWith(['workout-1', false, ['3.', '1.', '2.', '(1.)']])]
    #[TestWith(['workout-2', true, ['2.', '1.', '3.', '(1.)']])]
    public function testSortsRawLapValuesAndKeepsOriginalNumbers(string $sort, bool $ascending, array $expected): void
    {
        $table = $this->createSortingTable();
        $page = $this->renderPage('activity/tool/laps_table.html.twig', $table->templateData($sort, $ascending, false));

        $this->assertSame($expected, $page->filter('tbody td:first-child')->each(static fn (Crawler $cell): string => $cell->text()));
        $this->assertCount(1, $page->filter('tr[data-inactive] td[colspan="1"]'));
        $this->assertCount(1, $page->filter('#toggle-active-splits:not([checked])'));
        $this->assertCount($sort === 'default' ? 0 : 1, $page->filter('th[aria-sort=' . ($ascending ? 'ascending' : 'descending') . ']'));
    }

    public function testAbsentMeasurementsAndMixedWorkoutValuesSortLastOrAsText(): void
    {
        $translator = new FakeTranslator();
        $settings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator));
        $laps = new Laps($translator, $settings);
        foreach ([40, null, 20, null] as $measurement) {
            $lap = new Lap(300, 1, $translator, $settings);
            if ($measurement !== null) {
                $lap->setAdditionalValues([
                    SwimSeries::SWOLF => $measurement,
                ]);
            }
            $laps->add($lap);
        }
        $table = new LapWindowTable($laps, new Duration(), 0.0, PaceUnit::SecondsPerKilometer, InternalSport::Running, $translator, [
            'keys' => ['step'],
            'data' => [[
                'step' => 'Step 10',
            ], [
                'step' => 3,
            ], [
                'step' => 'Step 2',
            ], []],
        ]);
        $table->setAverage(300);

        $this->assertSame([3, 1, 2, 4], array_column($table->templateData('measurement-0')['rows'], 'number'));
        $this->assertSame([1, 3, 2, 4], array_column($table->templateData('measurement-0', false)['rows'], 'number'));
        $this->assertSame([2, 3, 1, 4], array_column($table->templateData('workout-0')['rows'], 'number'));
        $this->assertSame([1, 3, 2, 4], array_column($table->templateData('workout-0', false)['rows'], 'number'));
    }

    public function testSpeedSortingUsesTheSportUnitAndImperialDistancesRemainNumeric(): void
    {
        $table = $this->createSortingTable(PaceUnit::KilometerPerHour, DistanceUnitSystem::IMPERIAL);
        $data = $table->templateData('pace', true);
        $this->assertSame([3, 2, 1, 1], array_column($data['rows'], 'number'));
        $this->assertSame([true, true, false, true], array_column($data['rows'], 'is_active'));
        $data = $table->templateData('lapDistance', true);
        $this->assertSame([false, true, true, true], array_column($data['rows'], 'is_active'));
        $this->assertSame([1, 2, 3, 1], array_column($data['rows'], 'number'));
        $data = $table->templateData('workout-0', true);
        $this->assertSame([3, 1, 2, 1], array_column($data['rows'], 'number'));
        $data = $table->templateData('paceDifference', true);
        $this->assertSame([3, 2, 1, 1], array_column($data['rows'], 'number'));
        $this->assertSame([true, true, false, true], array_column($data['rows'], 'is_active'));
    }

    #[TestWith(['unknown'])]
    #[TestWith(['elevation'])]
    #[TestWith(['measurement-99'])]
    #[TestWith(['workout-99'])]
    public function testRejectsUnavailableSortFields(string $sort): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->createSortingTable()->templateData($sort);
    }

    private function createSortingTable(PaceUnit $unit = PaceUnit::SecondsPerKilometer, string $unitSystem = DistanceUnitSystem::METRIC): LapWindowTable
    {
        $translator = new FakeTranslator();
        $settings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => $unitSystem,
        ]));
        $laps = new Laps($translator, $settings);
        $distance = 0.0;
        $seconds = 0.0;
        foreach ([
            [2.0, 480.0, LapIntensity::Warmup, 160, 190, 300],
            [0.2, 60.0, LapIntensity::Rest, null, null, null],
            [0.5, 200.0, LapIntensity::Active, 150, 170, 200],
            [1.0, 450.0, LapIntensity::Active, 160, 180, 200],
        ] as [$km, $duration, $mode, $average, $maximum, $power]) {
            $lap = new Lap($duration, $km, $translator, $settings, $mode);
            $distance += $km;
            $seconds += $duration;
            $lap->setTrackDistance($distance);
            $lap->setTrackDuration($seconds);
            if ($average !== null) {
                $lap->setHR($average, $maximum);
            }
            if ($power !== null) {
                $lap->setAdditionalValues([
                    ActivityDetails::POWER => $power,
                ]);
            }
            $laps->add($lap);
        }

        $speedKey = FitWorkoutStep::ADD_TARGET_SPEED . ' low';
        $hrKey = FitWorkoutStep::ADD_TARGET_HR . ' high';
        $table = new LapWindowTable($laps, new Duration(300), 300.0, $unit, InternalSport::Running, $translator, [
            'keys' => [$speedKey, $hrKey, 'step'],
            'data' => [
                [
                    $speedKey => 3,
                    $hrKey => 140,
                    'step' => 'Step 10',
                ],
                [],
                [
                    $speedKey => 4,
                    $hrKey => 130,
                    'step' => 'Step 2',
                ],
                [
                    $speedKey => 2,
                    $hrKey => 150,
                    'step' => 'Step 20',
                ],
            ],
        ]);
        $table->setAverage(300);

        return $table;
    }

    #[DataProvider('paceUnits')]
    public function testColumnForPaceDependsOnTheUnit(PaceUnit $unit, string $expected, string $unexpected): void
    {
        $columns = array_column($this->createTable('1.000|5:00', $unit)->templateData()['columns'], 'label');

        $this->assertContains($expected, $columns);
        $this->assertNotContains($unexpected, $columns);
    }

    /**
     * @return iterable<string, array{PaceUnit, string, string}>
     */
    public static function paceUnits(): iterable
    {
        yield 'pace' => [PaceUnit::SecondsPerKilometer, 'Pace', 'Speed'];
        yield 'speed in km/h' => [PaceUnit::KilometerPerHour, 'Speed', 'Pace'];
        yield 'speed in m/s' => [PaceUnit::MeterPerSecond, 'Speed', 'Pace'];
    }

    #[TestWith([DistanceUnitSystem::METRIC, '+120/-30'])]
    #[TestWith([DistanceUnitSystem::IMPERIAL, '+394/-98'])]
    public function testElevationOfALapUsesTheDistanceUnit(string $unitSystem, string $expected): void
    {
        $translator = new FakeTranslator();
        $settings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => $unitSystem,
        ]));
        $lap = new Lap(300.0, 1.0, $translator, $settings);
        $lap->setElevation(120, 30);
        $laps = new Laps($translator, $settings);
        $laps->add($lap);
        $table = new LapWindowTable($laps, new Duration(), 0.0, PaceUnit::SecondsPerKilometer, InternalSport::Running, $translator);
        $table->setAverage(300);

        $this->assertContains($expected, $this->cellTexts($this->render($table)));
    }

    #[DataProvider('activeAndInactiveLaps')]
    public function testInactiveLapsCanOnlyBeHiddenIfThereAreAlsoActiveLaps(string $splits, int $expected): void
    {
        $page = $this->render($this->createTable($splits));

        $this->assertCount($expected, $page->filter('input#toggle-active-splits[type="checkbox"][checked]'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function activeAndInactiveLaps(): iterable
    {
        yield 'both' => ['1.000|5:00-R0.400|2:00', 1];
        yield 'only active' => ['1.000|5:00-1.000|5:00', 0];
        yield 'only inactive' => ['R1.000|5:00', 0];
    }

    public function testActiveAndInactiveLapsAreNumberedSeparately(): void
    {
        $page = $this->render($this->createTable('1.000|5:00-R0.400|2:00-1.000|5:00'));

        $this->assertSame(
            ['1.', '(1.)', '2.'],
            $page->filter('tbody td:first-child')
                ->each(static fn (Crawler $cell): string => $cell->text())
        );
        $this->assertCount(1, $page->filter('tr[data-inactive]'));
    }

    private function createTable(string $splits, PaceUnit $paceUnit = PaceUnit::SecondsPerKilometer): LapWindowTable
    {
        $translator = new FakeTranslator();
        $laps = new Laps($translator, new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)));
        $laps->readFrom(RoundCollection::fromString($splits));
        $table = new LapWindowTable($laps, new Duration(0), 0.0, $paceUnit, InternalSport::Running, $translator);
        $table->setAverage(300);

        return $table;
    }

    private function render(LapWindowTable $table): Crawler
    {
        return $this->renderPage('activity/tool/laps_table.html.twig', $table->templateData());
    }
}
