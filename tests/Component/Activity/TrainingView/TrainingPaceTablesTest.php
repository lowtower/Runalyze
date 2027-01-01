<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\TrainingView;

use App\Component\Activity\AccountActivityViewSettings;
use App\Component\Activity\ActivityDataview;
use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Data\RouteSeries;
use App\Component\Activity\Data\SwimSeries;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\Pause\Pause;
use App\Component\Activity\StrokeType;
use App\Component\Activity\TrainingView\Box\Distance as DistanceBox;
use App\Component\Activity\TrainingView\Box\FlightTime;
use App\Component\Activity\TrainingView\Box\PoolLength as PoolLengthBox;
use App\Component\Activity\TrainingView\Box\RPE;
use App\Component\Activity\TrainingView\Section\RowMessage;
use App\Component\Activity\TrainingView\Section\SectionHeartrate;
use App\Component\Activity\TrainingView\Section\SectionHRV;
use App\Component\Activity\TrainingView\Section\SectionLaps;
use App\Component\Activity\TrainingView\Section\SectionRouteOnlyElevation;
use App\Component\Activity\TrainingView\Section\SectionRouteOnlyMap;
use App\Component\Activity\TrainingView\Section\SectionRunningDynamics;
use App\Component\Activity\TrainingView\Section\SectionRunScribeData;
use App\Component\Activity\TrainingView\Section\SectionSwimLane;
use App\Component\Activity\TrainingView\Table\TableLaps;
use App\Component\Activity\TrainingView\Table\TableLapsComputed;
use App\Component\Activity\TrainingView\Table\TablePauses;
use App\Component\Activity\TrainingView\Table\TableSwimLane;
use App\Component\Activity\TrainingView\Table\TableSwimLaneAggregateInterval;
use App\Component\Activity\TrainingView\Table\TableZonesHeartrate;
use App\Component\Activity\TrainingView\Table\TableZonesPace;
use App\Component\Activity\Value\SignedDifference;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Configuration\Parameter\HeartRateUnit;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Sport\SportDetails;
use App\Component\Unit\PaceUnit;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class TrainingPaceTablesTest extends TestCase
{
    #[DataProvider('paceFormats')]
    public function testTablesUseTheSportUnit(int $unit, string $lap, string $lapUnit, string $zone, string $emptyAverage): void
    {
        $translator = new FakeTranslator();
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [0, 30, 60, 90, 120, 150, 180, 210, 240, 270, 300],
            TrackSeries::DISTANCE => [0, 0.2, 0.4, 0.65, 0.82, 1, 1.21, 1.32, 1.5, 1.75, 2],
            TrackSeries::HEARTRATE => [125, 140, 140, 155, 155, 155, 160, 160, 170, 175, 175],
        ]);
        $trackdata->calculatePaceArray();

        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new ActivityDetails([
            ActivityDetails::MAX_HR_USER => 190,
        ], $translator));
        $context->method('sport')->willReturn(SportDetails::fromRow([
            'speed' => $unit,
        ]));
        $context->method('trackdata')->willReturn($trackdata);
        $context->method('hasRoute')->willReturn(false);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)));

        $laps = new TableLapsComputed($context, $translator)->templateData();
        $this->assertSame($lap, $laps['bodies'][0]['rows'][0]['cells'][3]['content']);
        $this->assertSame($lapUnit, $laps['header'][3]['unit']);
        $paceZones = new TableZonesPace($context, $translator)->templateData();
        $this->assertNotNull($paceZones);
        $this->assertSame($zone, $paceZones['rows'][1]['zone']);
        $heartRateZones = new TableZonesHeartrate($context, $translator)->templateData();
        $this->assertNotNull($heartRateZones);
        $heartRateRows = $heartRateZones['rows'];
        $this->assertSame($emptyAverage, $heartRateRows[0]['average']);
        $this->assertSame(substr($zone, strlen('> ')), $heartRateRows[1]['average']);
    }

    /**
     * @param list<string> $labels
     */
    #[DataProvider('ownPaceZones')]
    public function testPaceTableUsesTheZonesOfTheSport(PaceUnit $unit, array $labels): void
    {
        $translator = new FakeTranslator();
        $trackdata = new TrackSeries([
            TrackSeries::TIME => range(0, 600, 10),
            TrackSeries::DISTANCE => [
                ...array_map(static fn (int $step): float => $step * 0.05, range(0, 20)),
                ...array_map(static fn (int $step): float => 1 + $step * 0.04, range(1, 20)),
                ...array_map(static fn (int $step): float => 1.8 + $step * 0.02, range(1, 20)),
            ],
        ]);
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('sport')->willReturn(new SportDetails(paceUnit: $unit, paceZones: [[
            'name' => 'Interval',
            'pace' => 200,
        ], [
            'pace' => 300,
        ]]));
        $context->method('trackdata')->willReturn($trackdata);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)));

        $table = new TableZonesPace($context, $translator)->templateData();

        $this->assertNotNull($table);
        $this->assertSame($labels, array_column($table['rows'], 'zone'));
        $this->assertSame(['3:10', '3:20', '3:30'], array_column($table['rows'], 'time'));
    }

    /**
     * @return iterable<string, array{PaceUnit, list<string>}>
     */
    public static function ownPaceZones(): iterable
    {
        yield 'pace' => [PaceUnit::SecondsPerKilometer, ["Interval faster than 3:20\u{A0}min/km", "5:00 - 3:20\u{A0}min/km", "slower than 5:00\u{A0}min/km"]];
        yield 'speed' => [PaceUnit::KilometerPerHour, ["Interval faster than 18,0\u{A0}km/h", "12,0 - 18,0\u{A0}km/h", "slower than 12,0\u{A0}km/h"]];
    }

    public function testZoneTablesUseExplicitAccountSettingsAndPreserveRecordedMaximum(): void
    {
        $translator = new FakeTranslator();
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [0, 60, 120],
            TrackSeries::DISTANCE => [0.0, 0.2, 0.4],
            TrackSeries::HEARTRATE => [150, 150, 150],
        ]);
        $owner = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'general.HEART_RATE_UNIT' => HeartRateUnit::HRRESERVE,
            'data.HF_MAX' => '200',
            'data.HF_REST' => '50',
        ]);
        $viewer = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'metric',
            'general.HEART_RATE_UNIT' => HeartRateUnit::HRMAX,
            'data.HF_MAX' => '180',
            'data.HF_REST' => '60',
        ]);
        $activity = new ActivityDetails([], $translator);
        $ownerContext = $this->zoneContext($owner, $activity, $trackdata);
        $viewerContext = $this->zoneContext($viewer, $activity, $trackdata);

        $ownerHeartRate = new TableZonesHeartrate($ownerContext, $translator);
        $viewerHeartRate = new TableZonesHeartrate($viewerContext, $translator);
        $ownerZones = $ownerHeartRate->templateData();
        $viewerZones = $viewerHeartRate->templateData();
        $this->assertNotNull($ownerZones);
        $this->assertNotNull($viewerZones);

        $this->assertSame("141–160\u{A0}bpm", $ownerZones['rows'][0]['range']);
        $this->assertSame("145–162\u{A0}bpm", $viewerZones['rows'][0]['range']);
        $this->assertStringContainsString('200 from the user body data', $ownerHeartRate->footerHint());
        $this->assertStringContainsString('180 from the user body data', $viewerHeartRate->footerHint());
        $this->assertStringEndsWith("\u{A0}mi", $ownerZones['rows'][0]['distance']);
        $this->assertStringEndsWith("\u{A0}km", $viewerZones['rows'][0]['distance']);

        $ownerPace = new TableZonesPace($ownerContext, $translator)->templateData();
        $viewerPace = new TableZonesPace($viewerContext, $translator)->templateData();
        $this->assertNotNull($ownerPace);
        $this->assertNotNull($viewerPace);

        $this->assertSame("67\u{A0}%", $ownerPace['rows'][0]['average']);
        $this->assertSame("83\u{A0}%", $viewerPace['rows'][0]['average']);
        $this->assertStringEndsWith("\u{A0}mi", $ownerPace['rows'][0]['distance']);
        $this->assertStringEndsWith("\u{A0}km", $viewerPace['rows'][0]['distance']);
        $this->assertEquals($ownerZones, new TableZonesHeartrate($ownerContext, $translator)->templateData());
        $this->assertEquals($ownerPace, new TableZonesPace($ownerContext, $translator)->templateData());

        $recorded = new ActivityDetails([
            ActivityDetails::MAX_HR_USER => 190,
        ], $translator);
        $recordedTable = new TableZonesHeartrate($this->zoneContext($owner, $recorded, $trackdata), $translator);

        $recordedZones = $recordedTable->templateData();
        $this->assertNotNull($recordedZones);
        $this->assertSame("134–152\u{A0}bpm", $recordedZones['rows'][0]['range']);
        $this->assertSame('Shows the default zones with a maximum user heart rate of 190 from the activity.', $recordedTable->footerHint());

        $owner->set('data.HF_MAX', '0');
        $invalidTable = new TableZonesHeartrate($ownerContext, $translator);

        $this->assertNull($invalidTable->templateData());
        $this->assertStringContainsString('no valid maximum heart rate', $invalidTable->footerHint());
    }

    public function testComputedLapsHaveTheLayoutOfManualLaps(): void
    {
        $translator = new FakeTranslator();
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [0, 300, 660, 780],
            TrackSeries::DISTANCE => [0.0, 1.0, 2.0, 2.5],
            TrackSeries::HEARTRATE => [150, 150, 160, 170],
        ]);
        $context = $this->zoneContext(new RunalyzeConfigurationList($translator), new ActivityDetails([
            ActivityDetails::SPLITS => '1.000|5:00-1.000|6:00-0.500|2:00',
        ], $translator), $trackdata);

        $computed = new TableLapsComputed($context, $translator)->templateData();
        $manual = new TableLaps($context, $translator)->templateData();
        $withoutHeartRate = static function (array $cells): array {
            unset($cells[5]);

            return array_values($cells);
        };

        $this->assertSame([
            'content' => 'avg. bpm',
            'title' => 'avg. Heart rate',
        ], $computed['header'][5]);
        $this->assertSame(['150', '160', '170'], array_map(static fn (array $row): string => $row['cells'][5]['content'], $computed['bodies'][0]['rows']));
        $this->assertSame($manual['header'], $withoutHeartRate($computed['header']));
        $this->assertEquals(
            array_column($manual['bodies'][0]['rows'], 'cells'),
            array_map($withoutHeartRate, array_column($computed['bodies'][0]['rows'], 'cells'))
        );
        $this->assertEquals($manual['bodies'][1], $computed['bodies'][1]);
    }

    public function testComputedLapsAndPausesUseTheAccountSettings(): void
    {
        $translator = new FakeTranslator();
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [0, 300, 600, 900],
            TrackSeries::DISTANCE => [0.0, 1.0, 2.0, 3.0],
            TrackSeries::HEARTRATE => [150, 150, 150, 150],
        ]);
        $trackdata->pauses()->add(new Pause(300, 60)->setHeartRateDetails(170, 150));
        $owner = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'general.HEART_RATE_UNIT' => HeartRateUnit::HRRESERVE,
            'data.HF_MAX' => '200',
            'data.HF_REST' => '50',
        ]);
        $viewer = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'metric',
            'general.HEART_RATE_UNIT' => HeartRateUnit::BPM,
        ]);
        $activity = new ActivityDetails([], $translator);
        $ownerContext = $this->zoneContext($owner, $activity, $trackdata);
        $viewerContext = $this->zoneContext($viewer, $activity, $trackdata);
        $ownerLaps = new TableLapsComputed($ownerContext, $translator)->templateData();
        $viewerLaps = new TableLapsComputed($viewerContext, $translator)->templateData();
        $ownerPauses = new TablePauses($ownerContext, $translator)->templateData();
        $viewerPauses = new TablePauses($viewerContext, $translator)->templateData();

        $this->assertStringEndsWith("\u{A0}mi", $ownerLaps['bodies'][0]['rows'][0]['cells'][1]['content']);
        $this->assertStringEndsWith("\u{A0}km", $viewerLaps['bodies'][0]['rows'][0]['cells'][1]['content']);
        $this->assertSame("80\u{A0}%", $ownerPauses['bodies'][0]['rows'][0]['cells'][3]['content']);
        $this->assertSame("-13\u{A0}%", $ownerPauses['bodies'][0]['rows'][0]['cells'][4]['content']);
        $this->assertSame("67\u{A0}%", $ownerPauses['bodies'][0]['rows'][0]['cells'][5]['content']);
        $this->assertSame("170\u{A0}bpm", $viewerPauses['bodies'][0]['rows'][0]['cells'][3]['content']);
        $this->assertSame("-20\u{A0}bpm", $viewerPauses['bodies'][0]['rows'][0]['cells'][4]['content']);
        $this->assertSame("150\u{A0}bpm", $viewerPauses['bodies'][0]['rows'][0]['cells'][5]['content']);
        $this->assertEquals($ownerLaps, new TableLapsComputed($ownerContext, $translator)->templateData());
        $this->assertSame($ownerPauses, new TablePauses($ownerContext, $translator)->templateData());

        $settingsOnlyContext = $this->createStub(ActivityPresentationContext::class);
        $settingsOnlyContext->method('activity')->willReturn($activity);
        $settingsOnlyContext->method('trackdata')->willReturn($trackdata);
        $settingsOnlyContext->method('sport')->willReturn($ownerContext->sport());
        $settingsOnlyContext->method('viewSettings')->willReturn(new AccountActivityViewSettings($owner));

        $this->assertSame($ownerPauses, new TablePauses($settingsOnlyContext, $translator)->templateData());
        $this->assertEquals($ownerLaps, new TableLapsComputed($settingsOnlyContext, $translator)->templateData());
        $this->assertEquals(
            new TableZonesHeartrate($ownerContext, $translator)->templateData(),
            new TableZonesHeartrate($settingsOnlyContext, $translator)->templateData()
        );
        $this->assertEquals(
            new TableZonesPace($ownerContext, $translator)->templateData(),
            new TableZonesPace($settingsOnlyContext, $translator)->templateData()
        );
    }

    public function testPauseTableDistinguishesMissingAndUnchangedHeartRate(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.HEART_RATE_UNIT' => HeartRateUnit::BPM,
        ]);
        $activity = new ActivityDetails([
            ActivityDetails::ELAPSED_TIME => 600,
        ], $translator);
        $trackdata = new TrackSeries();
        $trackdata->pauses()->add(new Pause(60, 30));
        $trackdata->pauses()->add(new Pause(300, 30)->setHeartRateDetails(150, 150));
        $context = $this->zoneContext($configuration, $activity, $trackdata);

        $data = new TablePauses($context, $translator)->templateData();
        $rows = $data['bodies'][0]['rows'];

        $this->assertCount(2, $rows);
        $this->assertCount(4, $rows[0]['cells']);
        $this->assertSame('', $rows[0]['cells'][3]['content']);
        $this->assertSame(3, $rows[0]['cells'][3]['colspan']);
        $this->assertSame("150\u{A0}bpm", $rows[1]['cells'][3]['content']);
        $this->assertSame('-', $rows[1]['cells'][4]['content']);
        $this->assertSame("150\u{A0}bpm", $rows[1]['cells'][5]['content']);
        $this->assertSame('1:00', $data['bodies'][1]['rows'][0]['cells'][1]['content']);
        $this->assertSame('10% of 10:00', $data['bodies'][1]['rows'][1]['cells'][1]['content']);
    }

    public function testHeartRateSectionRetainsPlotAndMenuWithoutMaximumHeartRate(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.HEART_RATE_UNIT' => HeartRateUnit::BPM,
            'data.HF_MAX' => '0',
        ]);
        $activity = new ActivityDetails([
            ActivityDetails::HR_AVG => 150,
            ActivityDetails::HR_AVG_ACTIVE => 145,
            ActivityDetails::TIME_IN_SECONDS => 120,
        ], $translator);
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [0, 60, 120],
            TrackSeries::HEARTRATE => [150, 150, 150],
        ]);
        $context = $this->zoneContext($configuration, $activity, $trackdata);
        $context->method('activityPlotSettings')->willReturn($configuration->getActivityView());
        $context->method('dataview')->willReturn(new ActivityDataview($activity, $translator, $context->viewSettings()));

        $data = new SectionHeartrate($context, $translator)->templateData();

        $this->assertSame('Heartrate data', $data['header']);
        $this->assertSame([
            'target' => 'training-view-tabbed-heartrate',
            'titles' => [
                'plot' => 'Heartrate plot',
                'zones' => 'Heartrate zones',
            ],
            'show_all' => true,
        ], $data['change_menu']);
        $this->assertCount(1, $data['rows']);
        $row = $data['rows'][0]['data'];
        $this->assertContains('145', array_column($row['info']['boxed_values'], 'value'));
        $this->assertSame('heartrate', $row['plot']['tabs'][0]['plot']['key']);
        $this->assertSame('zones', $row['plot']['tabs'][1]['key']);
        $this->assertNull($row['plot']['tabs'][1]['plot']);
        $this->assertNull($row['plot']['tabs'][1]['table']);
    }

    public function testRouteMapRespectsPrivacy(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator);
        $activity = new ActivityDetails([], $translator);
        $context = $this->zoneContext($configuration, $activity, new TrackSeries());
        $route = new RouteSeries([
            RouteSeries::GEOHASHES => ['u1xjhpfe7yvs', 'u1xjhzdtjx62'],
        ]);
        $context->method('route')->willReturn($route);
        $context->method('hasRoute')->willReturn(true);
        $context->method('hideMap')->willReturn(true);

        $this->assertSame([], new SectionRouteOnlyMap($context, $translator)->templateData());
        $this->assertSame([], new SectionRouteOnlyElevation($context, $translator)->templateData());
    }

    public function testOptionalSectionsOmitMissingData(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator);
        $activity = new ActivityDetails([], $translator);
        $context = $this->zoneContext($configuration, $activity, new TrackSeries());
        $context->method('hasHRV')->willReturn(false);
        $context->method('hasTrackdata')->willReturn(false);
        $context->method('swimdata')->willReturn(new SwimSeries());

        $this->assertSame([], new SectionHRV($context, $translator)->templateData());
        $this->assertSame([], new SectionRunningDynamics($context, $translator)->templateData());
        $this->assertSame([], new SectionRunScribeData($context, $translator)->templateData());
        $this->assertSame([], new SectionSwimLane($context, $translator)->templateData());
    }

    #[DataProvider('optionalBoxMeasurements')]
    public function testOptionalBoxesFormatMeasurements(?int $cadence, ?int $groundContact, ?int $rpe, string $expectedFlightTime, string $expectedRpe): void
    {
        $translator = new FakeTranslator();
        $settings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator));
        $activity = new ActivityDetails([
            ActivityDetails::CADENCE => $cadence,
            ActivityDetails::GROUNDCONTACT => $groundContact,
            ActivityDetails::RPE => $rpe,
        ], $translator);
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn($activity);
        $context->method('dataview')->willReturn(new ActivityDataview($activity, $translator, $settings));

        $flightTime = new FlightTime($context, $translator)->templateData();
        $rpeBox = new RPE($context, $translator)->templateData();

        $this->assertSame($expectedFlightTime, $flightTime['value']);
        $this->assertSame('ms', $flightTime['unit']);
        $this->assertSame($expectedRpe, $rpeBox['value']);
        $this->assertSame('rpe', $rpeBox['glossary']);
    }

    /**
     * @return iterable<string, array{?int, ?int, ?int, string, string}>
     */
    public static function optionalBoxMeasurements(): iterable
    {
        yield 'missing measurements' => [null, null, null, '-', '-'];
        yield 'measured values' => [100, 200, 7, '100', '7'];
    }

    #[DataProvider('boxedDistanceUnits')]
    public function testDistanceAndPoolLengthBoxesUseSettingsWithoutConfigurationList(string $unitSystem, string $distanceUnit, string $poolUnit, string $poolValue): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => $unitSystem,
        ]);
        $settings = new AccountActivityViewSettings($configuration);
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('configuration')->willReturn(null);
        $context->method('viewSettings')->willReturn($settings);
        $context->method('activity')->willReturn(new ActivityDetails([
            ActivityDetails::DISTANCE => 5.0,
        ], $translator));
        $context->method('swimdata')->willReturn(new SwimSeries([
            SwimSeries::POOL_LENGTH => 2500,
        ]));

        $distance = new DistanceBox($context, $translator)->templateData();
        $poolLength = new PoolLengthBox($context, $translator)->templateData();

        $this->assertSame($distanceUnit, $distance['unit']);
        $this->assertSame('Distance', $distance['info']);
        $this->assertSame($poolUnit, $poolLength['unit']);
        $this->assertSame($poolValue, $poolLength['value']);
        $this->assertSame('Pool length', $poolLength['info']);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function boxedDistanceUnits(): iterable
    {
        yield 'metric' => [DistanceUnitSystem::METRIC, 'km', 'm', '25'];
        yield 'imperial' => [DistanceUnitSystem::IMPERIAL, 'mi', 'yd', '27.34'];
    }

    public function testSwimmingTablesRetainMeterDistances(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
        ]);
        $activity = new ActivityDetails([
            ActivityDetails::DISTANCE => 0.1,
            ActivityDetails::TIME_IN_SECONDS => 92,
        ], $translator);
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [20, 42, 66, 92],
            TrackSeries::DISTANCE => [0.025, 0.05, 0.075, 0.1],
        ]);
        $swimdata = new SwimSeries([
            SwimSeries::POOL_LENGTH => 2500,
            SwimSeries::STROKE => [20, 22, 24, 26],
            SwimSeries::STROKETYPE => array_fill(0, 4, StrokeType::Freestyle->value),
            SwimSeries::SWOLF => [40, 44, 48, 52],
        ]);
        $context = $this->zoneContext($configuration, $activity, $trackdata);
        $context->method('swimdata')->willReturn($swimdata);

        $lanes = new TableSwimLane($context, $translator)->templateData();
        $intervals = new TableSwimLaneAggregateInterval($context, $translator)->templateData();

        $this->assertSame(['25m', '50m', '75m', '100m'], array_map(
            static fn (array $row): string => $row['cells'][1]['content'],
            $lanes['bodies'][0]['rows']
        ));
        $this->assertCount(1, $intervals['bodies'][0]['rows']);
        $this->assertSame('100m', $intervals['bodies'][0]['rows'][0]['cells'][1]['content']);
        $this->assertSame('100m', $intervals['bodies'][0]['rows'][0]['cells'][2]['content']);
    }

    public function testSwimmingLanesAreSummarizedForEachInterval(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityDetails([
            ActivityDetails::SPLITS => '0.050|0:42-R0.000|0:30-0.025|0:20',
        ], $translator);
        $context = $this->zoneContext(new RunalyzeConfigurationList($translator), $activity, new TrackSeries([
            TrackSeries::TIME => [20, 42, 72, 92],
            TrackSeries::DISTANCE => [0.025, 0.05, 0.05, 0.075],
        ]));
        $context->method('swimdata')->willReturn(new SwimSeries([
            SwimSeries::POOL_LENGTH => 2500,
            SwimSeries::STROKE => [20, 22, 0, 24],
            SwimSeries::STROKETYPE => [
                StrokeType::Freestyle->value,
                StrokeType::Freestyle->value,
                StrokeType::Break->value,
                StrokeType::Freestyle->value,
            ],
            SwimSeries::SWOLF => [40, 44, 0, 44],
        ]));

        $rows = new TableSwimLane($context, $translator)->templateData()['bodies'][0]['rows'];
        $contents = array_map(static fn (array $row): array => array_column($row['cells'], 'content'), $rows);

        $this->assertCount(6, $contents);
        $this->assertSame(['1./2', '50m', '', 'Ø 42', 'Ø 21', 'Summary'], $contents[2]);
        $this->assertSame('0:30', $contents[3][2]);
        $this->assertSame(['2./1', '25m', '', 'Ø 44', 'Ø 24', 'Summary'], $contents[5]);
    }

    public function testRecordedLapTableUsesSettingsWithoutConfigurationList(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityDetails([
            ActivityDetails::SPLITS => 'R1.000|5:00',
        ], $translator);
        $trackdata = new TrackSeries();
        $sport = new SportDetails(paceUnit: PaceUnit::SecondsPerKilometer);
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
        ]);
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('configuration')->willReturn(null);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings($configuration));
        $context->method('activity')->willReturn($activity);
        $context->method('trackdata')->willReturn($trackdata);
        $context->method('sport')->willReturn($sport);

        $imperial = new TableLaps($context, $translator);
        $this->assertSame("0.62\u{A0}mi", $imperial->templateData()['bodies'][0]['rows'][0]['cells'][1]['content']);
        $this->assertSame('5:00', $imperial->templateData()['bodies'][0]['rows'][0]['cells'][3]['content']);
        $this->assertSame('min/km', $imperial->templateData()['header'][3]['unit']);

        $configuration->set('general.DISTANCE_UNIT_SYSTEM', DistanceUnitSystem::METRIC);

        $metric = new TableLaps($context, $translator);
        $this->assertStringEndsWith("\u{A0}km", $metric->templateData()['bodies'][0]['rows'][0]['cells'][1]['content']);
        $this->assertSame('5:00', $metric->templateData()['bodies'][0]['rows'][0]['cells'][3]['content']);
    }

    public function testRecordedLapTableShowsRaceHalvesFromTrackdata(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::METRIC,
        ]);
        $activity = new ActivityDetails([
            ActivityDetails::DISTANCE => 2.0,
            ActivityDetails::TIME_IN_SECONDS => 620,
            ActivityDetails::SPLITS => '1|5:00-1|5:20',
        ], $translator);
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [0, 150, 300, 460, 620],
            TrackSeries::DISTANCE => [0.0, 0.5, 1.0, 1.5, 2.0],
        ]);
        $context = $this->zoneContext($configuration, $activity, $trackdata);
        $context->method('hasRaceResult')->willReturn(true);

        $rows = new TableLaps($context, $translator)->templateData()['bodies'][1]['rows'];

        $this->assertCount(4, $rows);
        $this->assertSame('1st/2nd Half', $rows[1]['cells'][0]['content']);
        $this->assertSame(5, $rows[1]['cells'][0]['colspan']);
        $this->assertStringEndsWith("\u{A0}km", $rows[2]['cells'][1]['content']);
        $this->assertSame($rows[2]['cells'][1]['content'], $rows[3]['cells'][1]['content']);
        $this->assertSame('5:00', $rows[2]['cells'][2]['content']);
        $this->assertSame('5:20', $rows[3]['cells'][2]['content']);
        $this->assertSame('5:00', $rows[2]['cells'][3]['content']);
        $this->assertSame('5:20', $rows[3]['cells'][3]['content']);
        $this->assertEquals(new SignedDifference(true, '+0:10'), $rows[2]['cells'][4]['content']);
        $this->assertEquals(new SignedDifference(false, '-0:10'), $rows[3]['cells'][4]['content']);
    }

    #[DataProvider('lapVisibility')]
    public function testLapSectionRendersManualComputedAndPaceGoalTabs(bool $isShared): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::METRIC,
        ]);
        $activity = new ActivityDetails([
            'id' => 42,
            ActivityDetails::DISTANCE => 2.0,
            ActivityDetails::TIME_IN_SECONDS => 620,
            ActivityDetails::SPLITS => '1|5:00-1|5:20',
            ActivityDetails::PACE_GOAL => json_encode([
                [
                    'pp_dist_m' => 1000,
                    'pp_t_s' => 310,
                    'dist_m' => 1000,
                    't_s' => 300,
                ],
                [
                    'pp_dist_m' => 1000,
                    'pp_t_s' => 310,
                    'dist_m' => 1000,
                    't_s' => 320,
                ],
            ], JSON_THROW_ON_ERROR),
        ], $translator);
        $context = $this->zoneContext($configuration, $activity, new TrackSeries([
            TrackSeries::TIME => [0, 300, 620],
            TrackSeries::DISTANCE => [0.0, 1.0, 2.0],
        ]));
        $context->method('activityPlotSettings')->willReturn($configuration->getActivityView());
        $context->method('isShared')->willReturn($isShared);

        $data = new SectionLaps($context, $translator)->templateData();

        $this->assertSame('Laps', $data['header']);
        $this->assertCount(3, $data['rows']);
        $this->assertSame(['Manual Laps', 'Computed Laps', 'Pace Goal'], $data['change_menu']['titles']);
        $this->assertFalse($data['change_menu']['show_all']);
        $this->assertSame(['plot', 'plot', 'table'], array_column(array_column(array_column($data['rows'], 'data'), 'plot'), 'kind'));
        $this->assertSame("5:00\u{A0}min/km", $data['rows'][2]['data']['plot']['table']['bodies'][0]['rows'][0]['cells'][8]['content']);
        foreach ($data['rows'] as $row) {
            $this->assertEquals(
                $isShared ? [] : [RowMessage::info('More details about your laps', 'activity/42/splits-info', 'big')],
                $row['data']['info']['header_messages']
            );
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function lapVisibility(): iterable
    {
        yield 'private' => [false];
        yield 'shared' => [true];
    }

    private function zoneContext(RunalyzeConfigurationList $configuration, ActivityDetails $activity, TrackSeries $trackdata): ActivityPresentationContext&Stub
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('configuration')->willReturn($configuration);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings($configuration));
        $context->method('activity')->willReturn($activity);
        $context->method('trackdata')->willReturn($trackdata);
        $context->method('sport')->willReturn(new SportDetails(paceUnit: PaceUnit::SecondsPerKilometer));

        return $context;
    }

    /**
     * @return iterable<string, array{int, string, string, string, string}>
     */
    public static function paceFormats(): iterable
    {
        yield 'pace' => [PaceUnit::SecondsPerKilometer->value, '2:30', 'min/km', "> 2:30\u{A0}min/km", '-'];
        yield 'speed' => [PaceUnit::KilometerPerHour->value, '24,0', 'km/h', "> 24,0\u{A0}km/h", "0,0\u{A0}km/h"];
    }
}
