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
use App\Tests\Fake\FakeTranslator;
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

    public function testColumnsDeclareHowTheyAreSorted(): void
    {
        $page = $this->render($this->createTable('W1.000|5:00'));

        $this->assertSame(
            ['order', 'type', 'distance', 'resulttime', 'distance', 'resulttime', 'false'],
            $page->filter('th[data-sorter]')
                ->extract(['data-sorter'])
        );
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
