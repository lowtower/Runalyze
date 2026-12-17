<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\TrainingView;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\Distance as DistanceBox;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\FlightTime;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\PoolLength as PoolLengthBox;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\RPE;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionHeartrate;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionHRV;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionLaps;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionRouteOnlyElevation;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionRouteOnlyMap;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionRunningDynamics;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionRunScribeData;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\SectionSwimLane;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\TrainingViewSectionRow;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableLaps;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableLapsComputed;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TablePauses;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableSwimLane;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableSwimLaneAggregateInterval;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableZonesHeartrate;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableZonesPace;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Configuration;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Model\Activity\Entity as Activity;
use Runalyze\Model\Route\Entity as Route;
use Runalyze\Model\Sport\Entity as Sport;
use Runalyze\Model\Swimdata\Entity as Swimdata;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Parameter\Application\HeartRateUnit;
use Runalyze\Parser\Activity\Common\Data\Pause\Pause;
use Runalyze\Profile\FitSdk\StrokeTypeProfile;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Runalyze\Translation\TranslatorRegistry;

#[Group('default')]
final class TrainingPaceTablesTest extends TestCase
{
    #[DataProvider('paceFormats')]
    public function testTablesUseTheSportUnit(int $unit, string $lap, string $zone, string $emptyAverage): void
    {
        $translator = new FakeTranslator();
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 30, 60, 90, 120, 150, 180, 210, 240, 270, 300],
            Trackdata::DISTANCE => [0, 0.2, 0.4, 0.65, 0.82, 1, 1.21, 1.32, 1.5, 1.75, 2],
            Trackdata::HEARTRATE => [125, 140, 140, 155, 155, 155, 160, 160, 170, 175, 175],
        ], $translator);
        $trackdata->calculatePaceArray();

        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn(new Activity([
            Activity::MAX_HR_USER => 190,
        ], $translator));
        $context->method('sport')->willReturn(new Sport([
            Sport::PACE_UNIT => $unit,
        ]));
        $context->method('trackdata')->willReturn($trackdata);
        $context->method('hasRoute')->willReturn(false);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)));

        $this->assertSame($lap, new TableLapsComputed($context, $translator)->templateData()['bodies'][0]['rows'][0]['cells'][2]['content']);
        $this->assertSame($zone, new TableZonesPace($context, $translator)->templateData()['rows'][1]['zone']);
        $heartRateRows = new TableZonesHeartrate($context, $translator)->templateData()['rows'];
        $this->assertSame($emptyAverage, $heartRateRows[0]['average']);
        $this->assertSame(substr($zone, strlen('&gt; ')), $heartRateRows[1]['average']);
    }

    public function testRowUsesContextPlotSettingsWithoutRegisteredTranslator(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $configuration = new RunalyzeConfigurationList($translator, [
                'activity-view.SHOW_SECTIONS_FULLHEIGHT' => 'false',
            ]);
            $context = $this->createStub(ActivityPresentationContext::class);
            $context->method('activityPlotSettings')->willReturn($configuration->getActivityView());

            $row = new class($context) extends TrainingViewSectionRow {
                protected function setContent(): void
                {
                    $this->withShadow = true;
                }

                protected function setPlot(): void {}
            };

            $this->assertSame('with-shadow', $row->templateData()['info']['class']);
            $this->assertTrue($row->templateData()['with_shadow']);

            $configuration->set('activity-view.SHOW_SECTIONS_FULLHEIGHT', 'true');

            $this->assertSame('fullheight', $row->templateData()['info']['class']);
            $this->assertFalse($row->templateData()['with_shadow']);
            $this->assertFalse(TranslatorRegistry::has());
        });
    }

    public function testZoneTablesUseExplicitAccountSettingsAndPreserveRecordedMaximum(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $trackdata = new Trackdata([
                Trackdata::TIME => [0, 60, 120],
                Trackdata::DISTANCE => [0.0, 0.2, 0.4],
                Trackdata::HEARTRATE => [150, 150, 150],
            ], $translator);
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
            $activity = new Activity(translator: $translator);
            $ownerContext = $this->zoneContext($owner, $activity, $trackdata);
            $viewerContext = $this->zoneContext($viewer, $activity, $trackdata);

            $ownerHeartRate = new TableZonesHeartrate($ownerContext, $translator);
            $viewerHeartRate = new TableZonesHeartrate($viewerContext, $translator);
            $ownerZones = $ownerHeartRate->templateData();
            $viewerZones = $viewerHeartRate->templateData();

            $this->assertStringContainsString('141 -160 bpm', (string) $ownerZones['rows'][0]['zone']);
            $this->assertStringContainsString('145 -162 bpm', (string) $viewerZones['rows'][0]['zone']);
            $this->assertStringContainsString('200 from the user body data', $ownerHeartRate->footerHint());
            $this->assertStringContainsString('180 from the user body data', $viewerHeartRate->footerHint());
            $this->assertStringEndsWith('&nbsp;mi', $ownerZones['rows'][0]['distance']);
            $this->assertStringEndsWith('&nbsp;km', $viewerZones['rows'][0]['distance']);

            $ownerPace = new TableZonesPace($ownerContext, $translator)->templateData();
            $viewerPace = new TableZonesPace($viewerContext, $translator)->templateData();

            $this->assertSame('67&nbsp;%', $ownerPace['rows'][0]['average']);
            $this->assertSame('83&nbsp;%', $viewerPace['rows'][0]['average']);
            $this->assertStringEndsWith('&nbsp;mi', $ownerPace['rows'][0]['distance']);
            $this->assertStringEndsWith('&nbsp;km', $viewerPace['rows'][0]['distance']);
            $this->assertSame($ownerZones, new TableZonesHeartrate($ownerContext, $translator)->templateData());
            $this->assertSame($ownerPace, new TableZonesPace($ownerContext, $translator)->templateData());

            $recorded = new Activity([
                Activity::MAX_HR_USER => 190,
            ], $translator);
            $recordedTable = new TableZonesHeartrate($this->zoneContext($owner, $recorded, $trackdata), $translator);

            $this->assertStringContainsString('134 -152 bpm', (string) $recordedTable->templateData()['rows'][0]['zone']);
            $this->assertStringContainsString('190 from the activity', $recordedTable->footerHint());

            $owner->set('data.HF_MAX', '0');
            $invalidTable = new TableZonesHeartrate($ownerContext, $translator);

            $this->assertNull($invalidTable->templateData());
            $this->assertStringContainsString('no valid maximum heart rate', $invalidTable->footerHint());
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    public function testComputedLapsAndPausesUseTheAccountSettings(): void
    {
        $translator = new FakeTranslator();
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 300, 600, 900],
            Trackdata::DISTANCE => [0.0, 1.0, 2.0, 3.0],
            Trackdata::HEARTRATE => [150, 150, 150, 150],
        ], $translator);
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
        $activity = new Activity(translator: $translator);
        $ownerContext = $this->zoneContext($owner, $activity, $trackdata);
        $viewerContext = $this->zoneContext($viewer, $activity, $trackdata);
        $ownerLaps = new TableLapsComputed($ownerContext, $translator)->templateData();
        $viewerLaps = new TableLapsComputed($viewerContext, $translator)->templateData();
        $ownerPauses = new TablePauses($ownerContext, $translator)->templateData();
        $viewerPauses = new TablePauses($viewerContext, $translator)->templateData();

        $this->assertStringEndsWith('&nbsp;mi', $ownerLaps['bodies'][0]['rows'][0]['cells'][0]['content']);
        $this->assertStringEndsWith('&nbsp;km', $viewerLaps['bodies'][0]['rows'][0]['cells'][0]['content']);
        $this->assertSame('80&nbsp;%', $ownerPauses['bodies'][0]['rows'][0]['cells'][3]['content']);
        $this->assertSame('-13&nbsp;%', $ownerPauses['bodies'][0]['rows'][0]['cells'][4]['content']);
        $this->assertSame('67&nbsp;%', $ownerPauses['bodies'][0]['rows'][0]['cells'][5]['content']);
        $this->assertSame('170&nbsp;bpm', $viewerPauses['bodies'][0]['rows'][0]['cells'][3]['content']);
        $this->assertSame('-20&nbsp;bpm', $viewerPauses['bodies'][0]['rows'][0]['cells'][4]['content']);
        $this->assertSame('150&nbsp;bpm', $viewerPauses['bodies'][0]['rows'][0]['cells'][5]['content']);
        $this->assertSame($ownerLaps, new TableLapsComputed($ownerContext, $translator)->templateData());
        $this->assertSame($ownerPauses, new TablePauses($ownerContext, $translator)->templateData());

        $settingsOnlyContext = $this->createStub(ActivityPresentationContext::class);
        $settingsOnlyContext->method('activity')->willReturn($activity);
        $settingsOnlyContext->method('trackdata')->willReturn($trackdata);
        $settingsOnlyContext->method('sport')->willReturn($ownerContext->sport());
        $settingsOnlyContext->method('viewSettings')->willReturn(new AccountActivityViewSettings($owner));

        $this->assertSame($ownerPauses, new TablePauses($settingsOnlyContext, $translator)->templateData());
        $this->assertSame($ownerLaps, new TableLapsComputed($settingsOnlyContext, $translator)->templateData());
        $this->assertSame(
            new TableZonesHeartrate($ownerContext, $translator)->templateData(),
            new TableZonesHeartrate($settingsOnlyContext, $translator)->templateData()
        );
        $this->assertSame(
            new TableZonesPace($ownerContext, $translator)->templateData(),
            new TableZonesPace($settingsOnlyContext, $translator)->templateData()
        );
    }

    public function testPauseTableDistinguishesMissingAndUnchangedHeartRateWithoutLegacyState(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $configuration = new RunalyzeConfigurationList($translator, [
                'general.HEART_RATE_UNIT' => HeartRateUnit::BPM,
            ]);
            $activity = new Activity([
                Activity::ELAPSED_TIME => 600,
            ], $translator);
            $trackdata = new Trackdata(translator: $translator);
            $trackdata->pauses()->add(new Pause(60, 30));
            $trackdata->pauses()->add(new Pause(300, 30)->setHeartRateDetails(150, 150));
            $context = $this->zoneContext($configuration, $activity, $trackdata);

            $data = new TablePauses($context, $translator)->templateData();
            $rows = $data['bodies'][0]['rows'];

            $this->assertCount(2, $rows);
            $this->assertCount(4, $rows[0]['cells']);
            $this->assertSame('', $rows[0]['cells'][3]['content']);
            $this->assertSame(3, $rows[0]['cells'][3]['colspan']);
            $this->assertSame('150&nbsp;bpm', $rows[1]['cells'][3]['content']);
            $this->assertSame('-', $rows[1]['cells'][4]['content']);
            $this->assertSame('150&nbsp;bpm', $rows[1]['cells'][5]['content']);
            $this->assertSame('1:00', $data['bodies'][1]['rows'][0]['cells'][1]['content']);
            $this->assertSame('10% of 10:00', $data['bodies'][1]['rows'][1]['cells'][1]['content']);
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    public function testHeartRateSectionRetainsPlotAndMenuWithoutMaximumHeartRate(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $configuration = new RunalyzeConfigurationList($translator, [
                'general.HEART_RATE_UNIT' => HeartRateUnit::BPM,
                'data.HF_MAX' => '0',
            ]);
            $activity = new Activity([
                Activity::HR_AVG => 150,
                Activity::HR_AVG_ACTIVE => 145,
                Activity::TIME_IN_SECONDS => 120,
            ], $translator);
            $trackdata = new Trackdata([
                Trackdata::TIME => [0, 60, 120],
                Trackdata::HEARTRATE => [150, 150, 150],
            ], $translator);
            $context = $this->zoneContext($configuration, $activity, $trackdata);
            $context->method('activityPlotSettings')->willReturn($configuration->getActivityView());
            $context->method('dataview')->willReturn(new ActivityDataview($activity, $translator, $context->viewSettings()));

            $data = new SectionHeartrate($context, $translator)->templateData();

            $this->assertSame('Heartrate data', $data['header']);
            $this->assertCount(3, $data['change_menu']);
            $this->assertStringContainsString('>Heartrate plot<', (string) $data['change_menu'][0]);
            $this->assertStringContainsString('>Heartrate zones<', (string) $data['change_menu'][1]);
            $this->assertStringEndsWith(' All</a>', $data['change_menu'][2]);
            $this->assertCount(1, $data['rows']);
            $row = $data['rows'][0]['data'];
            $this->assertContains('145', array_column($row['info']['boxed_values'], 'value'));
            $this->assertSame('heartrate', $row['plot']['tabs'][0]['plot']['key']);
            $this->assertSame('zones', $row['plot']['tabs'][1]['key']);
            $this->assertSame('', $row['plot']['tabs'][1]['html']);
            $this->assertNull($row['plot']['tabs'][1]['table']);
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    public function testRouteMapRespectsPrivacyWithoutLegacyState(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $configuration = new RunalyzeConfigurationList($translator);
            $activity = new Activity(translator: $translator);
            $context = $this->zoneContext($configuration, $activity, new Trackdata(translator: $translator));
            $route = $this->createStub(Route::class);
            $route->method('hasPositionData')->willReturn(true);
            $context->method('route')->willReturn($route);
            $context->method('hasRoute')->willReturn(true);
            $context->method('hideMap')->willReturn(true);

            $data = new SectionRouteOnlyMap($context, $translator)->templateData();

            $this->assertSame('Course', $data['header']);
            $this->assertCount(1, $data['rows']);
            $this->assertSame('training-map', $data['rows'][0]['data']['id']);
            $this->assertSame('', $data['rows'][0]['data']['content']);
            $this->assertSame([], new SectionRouteOnlyElevation($context, $translator)->templateData());
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    public function testOptionalSectionsOmitMissingDataWithoutLegacyState(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $configuration = new RunalyzeConfigurationList($translator);
            $activity = new Activity(translator: $translator);
            $context = $this->zoneContext($configuration, $activity, new Trackdata(translator: $translator));
            $context->method('hasHRV')->willReturn(false);
            $context->method('hasTrackdata')->willReturn(false);
            $context->method('swimdata')->willReturn(new Swimdata(translator: $translator));

            $this->assertSame([], new SectionHRV($context, $translator)->templateData());
            $this->assertSame([], new SectionRunningDynamics($context, $translator)->templateData());
            $this->assertSame([], new SectionRunScribeData($context, $translator)->templateData());
            $this->assertSame([], new SectionSwimLane($context, $translator)->templateData());
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    #[DataProvider('optionalBoxMeasurements')]
    public function testOptionalBoxesFormatMeasurementsWithoutLegacyState(?int $cadence, ?int $groundContact, ?int $rpe, string $expectedFlightTime, string $expectedRpe): void
    {
        new LegacyStateFixture()->run(function () use ($cadence, $groundContact, $rpe, $expectedFlightTime, $expectedRpe): void {
            $translator = new FakeTranslator();
            $settings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator));
            $activity = new Activity([
                Activity::CADENCE => $cadence,
                Activity::GROUNDCONTACT => $groundContact,
                Activity::RPE => $rpe,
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
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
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
        new LegacyStateFixture()->run(function () use ($unitSystem, $distanceUnit, $poolUnit, $poolValue): void {
            $translator = new FakeTranslator();
            $configuration = new RunalyzeConfigurationList($translator, [
                'general.DISTANCE_UNIT_SYSTEM' => $unitSystem,
            ]);
            $settings = new AccountActivityViewSettings($configuration);
            $context = $this->createStub(ActivityPresentationContext::class);
            $context->method('configuration')->willReturn(null);
            $context->method('viewSettings')->willReturn($settings);
            $context->method('activity')->willReturn(new Activity([
                Activity::DISTANCE => 5.0,
            ], $translator));
            $context->method('swimdata')->willReturn(new Swimdata([
                Swimdata::POOL_LENGTH => 2500,
            ], $translator));

            $distance = new DistanceBox($context, $translator)->templateData();
            $poolLength = new PoolLengthBox($context, $translator)->templateData();

            $this->assertSame($distanceUnit, $distance['unit']);
            $this->assertSame('Distance', $distance['info']);
            $this->assertSame($poolUnit, $poolLength['unit']);
            $this->assertSame($poolValue, $poolLength['value']);
            $this->assertSame('Pool length', $poolLength['info']);
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function boxedDistanceUnits(): iterable
    {
        yield 'metric' => [DistanceUnitSystem::METRIC, 'km', 'm', '25'];
        yield 'imperial' => [DistanceUnitSystem::IMPERIAL, 'mi', 'yd', '27.34'];
    }

    public function testSwimmingTablesRetainMeterDistancesWithoutLegacyState(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $configuration = new RunalyzeConfigurationList($translator, [
                'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
            ]);
            $activity = new Activity([
                Activity::DISTANCE => 0.1,
                Activity::TIME_IN_SECONDS => 92,
            ], $translator);
            $trackdata = new Trackdata([
                Trackdata::TIME => [20, 42, 66, 92],
                Trackdata::DISTANCE => [0.025, 0.05, 0.075, 0.1],
            ], $translator);
            $swimdata = new Swimdata([
                Swimdata::POOL_LENGTH => 2500,
                Swimdata::STROKE => [20, 22, 24, 26],
                Swimdata::STROKETYPE => array_fill(0, 4, StrokeTypeProfile::FREESTYLE),
                Swimdata::SWOLF => [40, 44, 48, 52],
            ], $translator);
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
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    public function testRecordedLapTableUsesSettingsWithoutConfigurationList(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $activity = new Activity([
                Activity::SPLITS => 'R1.000|5:00',
            ], $translator);
            $trackdata = new Trackdata(translator: $translator);
            $sport = new Sport([
                Sport::PACE_UNIT => PaceEnum::SECONDS_PER_KILOMETER,
            ]);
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
            $this->assertSame('0.62&nbsp;mi', $imperial->templateData()['bodies'][0]['rows'][0]['cells'][1]['content']);
            $this->assertSame('5:00<small>/km</small>', $imperial->templateData()['bodies'][0]['rows'][0]['cells'][3]['content']);

            $configuration->set('general.DISTANCE_UNIT_SYSTEM', DistanceUnitSystem::METRIC);

            $metric = new TableLaps($context, $translator);
            $this->assertStringEndsWith('&nbsp;km', $metric->templateData()['bodies'][0]['rows'][0]['cells'][1]['content']);
            $this->assertSame('5:00<small>/km</small>', $metric->templateData()['bodies'][0]['rows'][0]['cells'][3]['content']);
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    public function testRecordedLapTableShowsRaceHalvesFromTrackdataWithoutLegacyState(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $configuration = new RunalyzeConfigurationList($translator, [
                'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::METRIC,
            ]);
            $activity = new Activity([
                Activity::DISTANCE => 2.0,
                Activity::TIME_IN_SECONDS => 620,
                Activity::SPLITS => '1|5:00-1|5:20',
            ], $translator);
            $trackdata = new Trackdata([
                Trackdata::TIME => [0, 150, 300, 460, 620],
                Trackdata::DISTANCE => [0.0, 0.5, 1.0, 1.5, 2.0],
            ], $translator);
            $context = $this->zoneContext($configuration, $activity, $trackdata);
            $context->method('hasRaceResult')->willReturn(true);

            $rows = new TableLaps($context, $translator)->templateData()['bodies'][1]['rows'];

            $this->assertCount(5, $rows);
            $this->assertSame('1st/2nd Half', $rows[2]['cells'][0]['content']);
            $this->assertSame(5, $rows[2]['cells'][0]['colspan']);
            $this->assertStringEndsWith('&nbsp;km', $rows[3]['cells'][1]['content']);
            $this->assertSame($rows[3]['cells'][1]['content'], $rows[4]['cells'][1]['content']);
            $this->assertSame('5:00', $rows[3]['cells'][2]['content']);
            $this->assertSame('5:20', $rows[4]['cells'][2]['content']);
            $this->assertSame('5:00/km', $rows[3]['cells'][3]['content']);
            $this->assertSame('5:20/km', $rows[4]['cells'][3]['content']);
            $this->assertSame('<span class="plus">+0:10/km</span>', $rows[3]['cells'][4]['content']);
            $this->assertSame('<span class="minus">-0:10/km</span>', $rows[4]['cells'][4]['content']);
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    #[DataProvider('lapVisibility')]
    public function testLapSectionRendersManualComputedAndPaceGoalTabsWithoutLegacyState(bool $isShared): void
    {
        new LegacyStateFixture()->run(function () use ($isShared): void {
            $translator = new FakeTranslator();
            $configuration = new RunalyzeConfigurationList($translator, [
                'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::METRIC,
            ]);
            $activity = new Activity([
                'id' => 42,
                Activity::DISTANCE => 2.0,
                Activity::TIME_IN_SECONDS => 620,
                Activity::SPLITS => '1|5:00-1|5:20',
                Activity::PACE_GOAL => json_encode([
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
            $context = $this->zoneContext($configuration, $activity, new Trackdata([
                Trackdata::TIME => [0, 300, 620],
                Trackdata::DISTANCE => [0.0, 1.0, 2.0],
            ], $translator));
            $context->method('activityPlotSettings')->willReturn($configuration->getActivityView());
            $context->method('isShared')->willReturn($isShared);

            $data = new SectionLaps($context, $translator)->templateData();

            $this->assertSame('Laps', $data['header']);
            $this->assertCount(3, $data['rows']);
            $this->assertStringContainsString('>Manual Laps<', (string) $data['change_menu'][0]);
            $this->assertStringContainsString('>Computed Laps<', (string) $data['change_menu'][1]);
            $this->assertStringContainsString('>Pace Goal<', (string) $data['change_menu'][2]);
            $this->assertSame('laps_manual', $data['rows'][0]['data']['plot']['plot']['key']);
            $this->assertSame('laps_computed', $data['rows'][1]['data']['plot']['plot']['key']);
            $this->assertSame('table', $data['rows'][2]['data']['plot']['kind']);
            $this->assertSame('5:00/km', $data['rows'][2]['data']['plot']['table']['bodies'][0]['rows'][0]['cells'][8]['content']);
            foreach ($data['rows'] as $row) {
                if ($isShared) {
                    $this->assertSame('', $row['data']['info']['header']);
                } else {
                    $this->assertSame('<p class="info"><a data-size="big" class="window" href="activity/42/splits-info">More details about your laps</a></p>', $row['data']['info']['header']);
                }
            }
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function lapVisibility(): iterable
    {
        yield 'private' => [false];
        yield 'shared' => [true];
    }

    private function zoneContext(RunalyzeConfigurationList $configuration, Activity $activity, Trackdata $trackdata): ActivityPresentationContext&Stub
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('configuration')->willReturn($configuration);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings($configuration));
        $context->method('activity')->willReturn($activity);
        $context->method('trackdata')->willReturn($trackdata);
        $context->method('sport')->willReturn(new Sport([
            Sport::PACE_UNIT => PaceEnum::SECONDS_PER_KILOMETER,
        ]));

        return $context;
    }

    /**
     * @return iterable<string, array{int, string, string, string}>
     */
    public static function paceFormats(): iterable
    {
        yield 'pace' => [PaceEnum::SECONDS_PER_KILOMETER, '2:30<small>/km</small>', '&gt; 2:30/km', '-'];
        yield 'speed' => [PaceEnum::KILOMETER_PER_HOUR, '24,0<small>&nbsp;km/h</small>', '&gt; 24,0&nbsp;km/h', '0,0&nbsp;km/h'];
    }
}
