<?php

declare(strict_types=1);

namespace Runalyze\View\Activity;

use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationDataProvider;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Configuration;
use Runalyze\Model;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;

#[Group('default')]
final class ContextTest extends TestCase
{
    private ActivityPresentationContext $context;

    protected function setUp(): void
    {
        $this->context = new \ReflectionClass(ActivityPresentationContext::class)
            ->newInstanceWithoutConstructor();
    }

    public function testActivityReturnsThePropertySetViaConstructor(): void
    {
        $activity = $this->newInstanceOf(Model\Activity\Entity::class);
        $this->setProperty('Activity', $activity);

        $this->assertSame($activity, $this->context->activity());
    }

    public function testTrackdataReturnsThePropertySetViaConstructor(): void
    {
        $trackdata = $this->newInstanceOf(Model\Trackdata\Entity::class);
        $this->setProperty('Trackdata', $trackdata);

        $this->assertSame($trackdata, $this->context->trackdata());
    }

    public function testSwimdataReturnsThePropertySetViaConstructor(): void
    {
        $swimdata = $this->newInstanceOf(Model\Swimdata\Entity::class);
        $this->setProperty('Swimdata', $swimdata);

        $this->assertSame($swimdata, $this->context->swimdata());
    }

    public function testHrvReturnsThePropertySetViaConstructor(): void
    {
        $hrv = $this->newInstanceOf(Model\HRV\Entity::class);
        $this->setProperty('HRV', $hrv);

        $this->assertSame($hrv, $this->context->hrv());
    }

    public function testSportReturnsThePropertySetViaConstructor(): void
    {
        $sport = $this->newInstanceOf(Model\Sport\Entity::class);
        $this->setProperty('Sport', $sport);

        $this->assertSame($sport, $this->context->sport());
    }

    public function testRouteReturnsThePropertySetViaConstructor(): void
    {
        $route = $this->newInstanceOf(Model\Route\Entity::class);
        $this->setProperty('Route', $route);

        $this->assertSame($route, $this->context->route());
    }

    public function testRaceResultReturnsThePropertySetViaConstructor(): void
    {
        $raceResult = $this->newInstanceOf(Model\RaceResult\Entity::class);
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
        $this->setProperty('Route', $this->newInstanceOf(Model\Route\Entity::class));

        $this->assertTrue($this->context->hasRoute());
    }

    public function testHasRouteIsFalseWhenRoutePropertyIsNull(): void
    {
        $this->setProperty('Route', null);

        $this->assertFalse($this->context->hasRoute());
    }

    public function testHasSwimdataIsTrueWhenSwimdataPropertyIsASwimdataEntity(): void
    {
        $this->setProperty('Swimdata', $this->newInstanceOf(Model\Swimdata\Entity::class));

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
        $this->setProperty('Activity', new Model\Activity\Entity(translator: new FakeTranslator()));

        $this->assertSame([], $this->context->equipment());
        $this->assertSame([], $this->context->tags());
    }

    public function testLegacyAgeGradeYearsAgoUsesTheCurrentCalendarYear(): void
    {
        $activity = new Model\Activity\Entity([
            Model\Activity\Entity::TIMESTAMP => gmmktime(12, 0, 0, 6, 15, 2020),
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

        $legacy = new LegacyActivityViewSettings($translator);
        $this->assertSame(Configuration::ActivityForm($translator)->correctElevation(), $legacy->isAutomaticElevationCorrectionActivated());
        $this->assertSame(Configuration::ActivityView($translator)->elevationMethod(), $legacy->elevationCalculationMethod());
        $this->assertSame(Configuration::ActivityView($translator)->elevationMinDiff(), $legacy->elevationCalculationThreshold());
        $this->assertSame(Configuration::VO2max($translator)->correctionForPositiveElevation(), $legacy->additionalDistancePerPositiveElevation());
        $this->assertSame(Configuration::VO2max($translator)->correctionForNegativeElevation(), $legacy->additionalDistancePerNegativeElevation());
    }

    public function testLegacyVo2maxDisplayAndIconUseTheSameConfiguredFactor(): void
    {
        $translator = new FakeTranslator();
        new LegacyStateFixture()->run(function () use ($translator): void {
            $data = Configuration::Data($translator);
            $data->updateVO2maxCorrector(1.25);
            $settings = new LegacyActivityViewSettings($translator);

            $this->assertEqualsWithDelta(1.25, $settings->vo2maxCorrectionFactor(), PHP_FLOAT_EPSILON);
            $this->assertEqualsWithDelta(1.25, $settings->vo2maxIconCorrectionFactor(), PHP_FLOAT_EPSILON);

            $data->updateVO2maxCorrector(0.0);

            $this->assertEqualsWithDelta(0.0, $settings->vo2maxCorrectionFactor(), PHP_FLOAT_EPSILON);
            $this->assertEqualsWithDelta(0.0, $settings->vo2maxIconCorrectionFactor(), PHP_FLOAT_EPSILON);

            Configuration::VO2max($translator)->setValues([
                'VO2MAX_MANUAL_CORRECTOR' => '0.9',
            ]);

            $this->assertEqualsWithDelta(0.9, $settings->vo2maxCorrectionFactor(), PHP_FLOAT_EPSILON);
            $this->assertEqualsWithDelta(0.9, $settings->vo2maxIconCorrectionFactor(), PHP_FLOAT_EPSILON);
        }, $translator);
    }

    public function testLegacyContextRetainsCurrentPlotSettings(): void
    {
        $translator = new FakeTranslator();
        $this->setProperty('translator', $translator);
        $this->setProperty('settings', new LegacyActivityViewSettings($translator));

        $legacy = Configuration::ActivityView($translator);

        $this->assertSame($legacy, $this->context->activityPlotSettings());
        $this->assertSame($legacy->plotPrecision(), $this->context->activityPlotSettings()->getPlotPrecision());
        $this->assertSame($legacy->usesTimeAsXAxis(), $this->context->activityPlotSettings()->usesTimeAsXAxis());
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

    public function testLegacyMapSettingsRetainCurrentConfiguration(): void
    {
        $translator = new FakeTranslator();
        $this->setProperty('translator', $translator);
        $this->setProperty('settings', new LegacyActivityViewSettings($translator));

        $legacy = Configuration::ActivityView($translator);
        $settings = $this->context->activityMapSettings();

        $this->assertSame($legacy->mapLayer(), $settings->layer);
        $this->assertSame($legacy->mapZoomOnScroll(), $settings->zoomOnScroll);
        $this->assertSame($legacy->routePrecision(), $settings->routePrecision);
        $this->assertSame($legacy->routeBreak(), $settings->routeBreak);
        $this->assertSame(Configuration::General($translator)->distanceUnitSystem(), $settings->distanceUnit);
    }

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
