<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationDataProvider;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\HrvSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\RaceResultDetails;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class ActivityPresentationContextTest extends TestCase
{
    private ActivityPresentationContext $context;

    protected function setUp(): void
    {
        $this->context = new \ReflectionClass(ActivityPresentationContext::class)
            ->newInstanceWithoutConstructor();
    }

    public function testActivityReturnsThePropertySetViaConstructor(): void
    {
        $activity = $this->newInstanceOf(ActivityDetails::class);
        $this->setProperty('Activity', $activity);

        $this->assertSame($activity, $this->context->activity());
    }

    public function testTrackdataReturnsThePropertySetViaConstructor(): void
    {
        $trackdata = $this->newInstanceOf(TrackSeries::class);
        $this->setProperty('Trackdata', $trackdata);

        $this->assertSame($trackdata, $this->context->trackdata());
    }

    public function testSwimdataReturnsThePropertySetViaConstructor(): void
    {
        $swimdata = $this->newInstanceOf(SwimSeries::class);
        $this->setProperty('Swimdata', $swimdata);

        $this->assertSame($swimdata, $this->context->swimdata());
    }

    public function testHrvReturnsThePropertySetViaConstructor(): void
    {
        $hrv = $this->newInstanceOf(HrvSeries::class);
        $this->setProperty('HRV', $hrv);

        $this->assertSame($hrv, $this->context->hrv());
    }

    public function testSportReturnsThePropertySetViaConstructor(): void
    {
        $sport = $this->newInstanceOf(SportDetails::class);
        $this->setProperty('Sport', $sport);

        $this->assertSame($sport, $this->context->sport());
    }

    public function testRouteReturnsThePropertySetViaConstructor(): void
    {
        $route = $this->newInstanceOf(RouteSeries::class);
        $this->setProperty('Route', $route);

        $this->assertSame($route, $this->context->route());
    }

    public function testRaceResultReturnsThePropertySetViaConstructor(): void
    {
        $raceResult = $this->newInstanceOf(RaceResultDetails::class);
        $this->setProperty('RaceResult', $raceResult);

        $this->assertSame($raceResult, $this->context->raceResult());
    }

    public function testDataviewReturnsThePropertySetViaConstructor(): void
    {
        $dataview = $this->newInstanceOf(ActivityDataview::class);
        $this->setProperty('Dataview', $dataview);

        $this->assertSame($dataview, $this->context->dataview());
    }

    public function testHasRouteIsTrueWhenRoutePropertyIsARouteEntity(): void
    {
        $this->setProperty('Route', $this->newInstanceOf(RouteSeries::class));

        $this->assertTrue($this->context->hasRoute());
    }

    public function testHasRouteIsFalseWhenRoutePropertyIsNull(): void
    {
        $this->setProperty('Route', null);

        $this->assertFalse($this->context->hasRoute());
    }

    public function testHasSwimdataIsTrueWhenSwimdataPropertyIsASwimdataEntity(): void
    {
        $this->setProperty('Swimdata', $this->newInstanceOf(SwimSeries::class));

        $this->assertTrue($this->context->hasSwimdata());
    }

    public function testHasSwimdataIsFalseWhenSwimdataPropertyIsNull(): void
    {
        $this->setProperty('Swimdata', null);

        $this->assertFalse($this->context->hasSwimdata());
    }

    public function testUnsavedActivityDoesNotLoadEquipmentOrTags(): void
    {
        $provider = $this->createMock(ActivityPresentationDataProvider::class);
        $provider->expects($this->never())->method('equipmentForActivity');
        $provider->expects($this->never())->method('tagForActivity');
        $this->setProperty('dataProvider', $provider);
        $this->setProperty('Activity', new ActivityDetails([], new FakeTranslator()));

        $this->assertSame([], $this->context->equipment());
        $this->assertSame([], $this->context->tags());
    }

    public function testLegacyAgeGradeYearsAgoUsesTheCurrentCalendarYear(): void
    {
        $activity = new ActivityDetails([
            ActivityDetails::TIMESTAMP => gmmktime(12, 0, 0, 6, 15, 2020),
        ], new FakeTranslator());
        $this->setProperty('Activity', $activity);
        $this->setProperty('ageGradeReferenceYear', null);

        $this->assertSame((int) date('Y') - 2020, $this->context->ageGradeYearsAgo());
    }

    public function testRouteAccessWithoutRouteIsRejected(): void
    {
        $this->setProperty('Route', null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The activity has no route.');

        $this->context->route();
    }

    public function testSwimdataAccessWithoutSwimdataIsRejected(): void
    {
        $this->setProperty('Swimdata', null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The activity has no swim data.');

        $this->context->swimdata();
    }

    public function testRaceResultAccessWithoutRaceResultIsRejected(): void
    {
        $this->setProperty('RaceResult', null);

        $this->assertFalse($this->context->hasRaceResult());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The activity has no race result.');

        $this->context->raceResult();
    }

    public function testExplicitPlotSettingsAreReturnedWithoutLegacyConfiguration(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '50m',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);
        $this->setProperty('translator', $translator);
        $this->setProperty('settings', new AccountActivityViewSettings($configuration));

        $this->assertSame($configuration->getActivityView(), $this->context->activityPlotSettings());
        $this->assertSame('50m', $this->context->activityPlotSettings()->getPlotPrecision()->valueAsString());
        $this->assertTrue($this->context->activityPlotSettings()->usesTimeAsXAxis());
    }

    public function testElevationSettingsAreResolvedByThePresentationSettings(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'activity-form.TRAINING_DO_ELEVATION' => 'false',
            'activity-view.ELEVATION_TRESHOLD' => '7',
            'vo2max.VO2MAX_USE_CORRECTION_FOR_ELEVATION' => 'true',
            'vo2max.VO2MAX_CORRECTION_POSITIVE_ELEVATION' => '5',
            'vo2max.VO2MAX_CORRECTION_NEGATIVE_ELEVATION' => '-3',
        ]);
        $this->setProperty('settings', new AccountActivityViewSettings($configuration));

        $this->assertFalse($this->context->isAutomaticElevationCorrectionActivated());
        $this->assertSame(7, $this->context->viewSettings()->elevationCalculationThreshold());
        $this->assertTrue($this->context->viewSettings()->elevationCalculationMethod()->usesThreshold());
        $this->assertTrue($this->context->viewSettings()->useElevationCorrection());
        $this->assertSame(5, $this->context->viewSettings()->additionalDistancePerPositiveElevation());
        $this->assertSame(-3, $this->context->viewSettings()->additionalDistancePerNegativeElevation());

        $configuration->set('activity-form.TRAINING_DO_ELEVATION', 'true');
        $configuration->set('activity-view.ELEVATION_TRESHOLD', '12');
        $configuration->set('vo2max.VO2MAX_USE_CORRECTION_FOR_ELEVATION', 'false');
        $configuration->set('vo2max.VO2MAX_CORRECTION_POSITIVE_ELEVATION', '3');
        $configuration->set('vo2max.VO2MAX_CORRECTION_NEGATIVE_ELEVATION', '-2');

        $this->assertTrue($this->context->isAutomaticElevationCorrectionActivated());
        $this->assertSame(12, $this->context->viewSettings()->elevationCalculationThreshold());
        $this->assertFalse($this->context->viewSettings()->useElevationCorrection());
        $this->assertSame(3, $this->context->viewSettings()->additionalDistancePerPositiveElevation());
        $this->assertSame(-2, $this->context->viewSettings()->additionalDistancePerNegativeElevation());
    }

    public function testVo2maxDisplayAndIconUseTheSameConfiguredFactor(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'data.VO2MAX_CORRECTOR' => '1.25',
            'vo2max.VO2MAX_MANUAL_CORRECTOR' => '',
        ]);
        $settings = new AccountActivityViewSettings($configuration);

        $this->assertEqualsWithDelta(1.25, $settings->vo2maxCorrectionFactor(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.25, $settings->vo2maxIconCorrectionFactor(), PHP_FLOAT_EPSILON);

        $configuration->set('data.VO2MAX_CORRECTOR', '0.0');

        $this->assertEqualsWithDelta(0.0, $settings->vo2maxCorrectionFactor(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $settings->vo2maxIconCorrectionFactor(), PHP_FLOAT_EPSILON);

        $configuration->set('vo2max.VO2MAX_MANUAL_CORRECTOR', '0.9');

        $this->assertEqualsWithDelta(0.9, $settings->vo2maxCorrectionFactor(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.9, $settings->vo2maxIconCorrectionFactor(), PHP_FLOAT_EPSILON);
    }

    public function testContextRetainsUpdatedPlotSettings(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '50m',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);
        $this->setProperty('translator', $translator);
        $this->setProperty('settings', new AccountActivityViewSettings($configuration));
        $plotSettings = $this->context->activityPlotSettings();

        $configuration->set('activity-view.TRAINING_PLOT_PRECISION', '200points');
        $configuration->set('activity-view.TRAINING_PLOT_XAXIS_TIME', 'false');

        $this->assertSame($plotSettings, $this->context->activityPlotSettings());
        $this->assertSame('200points', $plotSettings->getPlotPrecision()->valueAsString());
        $this->assertFalse($plotSettings->usesTimeAsXAxis());
    }

    public function testExplicitMapSettingsUseAccountConfiguration(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'activity-view.TRAINING_LEAFLET_LAYER' => 'OpenTopoMap',
            'activity-view.TRAINING_MAP_ZOOM_ON_SCROLL' => 'true',
            'activity-view.GMAP_PATH_PRECISION' => '2',
            'activity-view.GMAP_PATH_BREAK' => 'no',
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
        ]);
        $this->setProperty('translator', $translator);
        $this->setProperty('settings', new AccountActivityViewSettings($configuration));

        $settings = $this->context->activityMapSettings();

        $this->assertSame('OpenTopoMap', $settings->layer);
        $this->assertTrue($settings->zoomOnScroll);
        $this->assertSame('2', $settings->routePrecision->valueAsString());
        $this->assertTrue($settings->routeBreak->never());
        $this->assertTrue($settings->distanceUnit->isImperial());
    }

    public function testMapSettingsReflectUpdatedAccountConfiguration(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'activity-view.TRAINING_LEAFLET_LAYER' => 'OpenTopoMap',
            'activity-view.TRAINING_MAP_ZOOM_ON_SCROLL' => 'true',
            'activity-view.GMAP_PATH_PRECISION' => '2',
            'activity-view.GMAP_PATH_BREAK' => 'no',
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
        ]);
        $this->setProperty('translator', $translator);
        $this->setProperty('settings', new AccountActivityViewSettings($configuration));

        $configuration->set('activity-view.TRAINING_LEAFLET_LAYER', 'OpenStreetMap');
        $configuration->set('activity-view.TRAINING_MAP_ZOOM_ON_SCROLL', 'false');
        $configuration->set('activity-view.GMAP_PATH_PRECISION', '5');
        $configuration->set('activity-view.GMAP_PATH_BREAK', '15');
        $configuration->set('general.DISTANCE_UNIT_SYSTEM', 'metric');

        $settings = $this->context->activityMapSettings();

        $this->assertSame('OpenStreetMap', $settings->layer);
        $this->assertFalse($settings->zoomOnScroll);
        $this->assertSame('5', $settings->routePrecision->valueAsString());
        $this->assertSame('15', $settings->routeBreak->valueAsString());
        $this->assertFalse($settings->distanceUnit->isImperial());
    }

    /**
     * @param class-string $class
     */
    private function newInstanceOf(string $class): object
    {
        return new \ReflectionClass($class)->newInstanceWithoutConstructor();
    }

    private function setProperty(string $name, mixed $value): void
    {
        $property = new \ReflectionProperty(ActivityPresentationContext::class, $name);
        $property->setValue($this->context, $value);
    }
}
