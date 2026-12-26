<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Lap;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\LapIntensity;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Laps;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowTable;
use Runalyze\Bundle\CoreBundle\Component\Activity\Round\RoundCollection;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Component\DomCrawler\Crawler;

#[CoversClass(LapWindowTable::class)]
#[Group('default')]
final class LapWindowTableTest extends TestCase
{
    use RendersTemplatesTrait;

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

        $html = $this->render($table);

        $this->assertStringContainsString('Cadence', $html);
        $this->assertStringContainsString('Ground contact time', $html);
        $this->assertStringContainsString('Ground contact balance', $html);
        $this->assertStringContainsString('Vertical oscillation', $html);
        $this->assertStringContainsString('Vertical ratio', $html);
        $this->assertStringContainsString('Stride length', $html);
        $this->assertStringContainsString('<th class="small">VO<sub>2</sub>max</th>', $html);
        $this->assertStringContainsString('Total strokes', $html);
        $this->assertStringContainsString('Swolf', $html);
        $this->assertStringContainsString('SWOLFcycles', $html);
        $this->assertStringContainsString('<td>20.5</td>', $html);
        $this->assertStringContainsString('<td colspan="14"></td>', $html);
    }

    public function testColumnsDeclareHowTheyAreSorted(): void
    {
        $page = new Crawler($this->render($this->createTable('W1.000|5:00')));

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

        $this->assertStringContainsString('<td>' . $expected . '</td>', $this->render($table));
    }

    #[DataProvider('activeAndInactiveLaps')]
    public function testInactiveLapsCanOnlyBeHiddenIfThereAreAlsoActiveLaps(string $splits, int $expected): void
    {
        $page = new Crawler($this->render($this->createTable($splits)));

        $this->assertCount($expected, $page->filter('input[data-runalyze-visibility-target="#rounds-info-window tr.unimportant"][checked]'));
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
        $page = new Crawler($this->render($this->createTable('1.000|5:00-R0.400|2:00-1.000|5:00')));

        $this->assertSame(
            ['1.', '(1.)', '2.'],
            $page->filter('td.small')
                ->each(static fn (Crawler $cell): string => $cell->text())
        );
        $this->assertCount(1, $page->filter('tr.unimportant'));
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

    private function render(LapWindowTable $table): string
    {
        return $this->renderTemplate('activity/tool/laps_table.html.twig', $table->templateData());
    }
}
