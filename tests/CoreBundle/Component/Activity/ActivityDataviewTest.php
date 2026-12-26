<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Sources;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Dataset\Keys\RaceResult as RaceResultKey;
use Runalyze\Dataset\Keys\Temperature as TemperatureKey;
use Runalyze\Dataset\Keys\Weather as WeatherKey;
use Runalyze\Dataset\Keys\Wind as WindKey;
use Runalyze\Model\Activity\Entity as ActivityEntity;
use Runalyze\Model\Sport\Entity as SportEntity;
use Runalyze\Profile\Weather\WeatherConditionProfile;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class ActivityDataviewTest extends TestCase
{
    public function testTrainingPartnerLinksEncodeSearchValues(): void
    {
        $view = $this->context([
            ActivityEntity::PARTNER => 'Anna + Ben, Chris',
        ], [])->dataview();

        $this->assertSame(
            '<a data-size="big" class="window" href="my/search?get=true&partner=Anna+%2B+Ben&opt[partner]=like">Anna + Ben</a>, '
            . '<a data-size="big" class="window" href="my/search?get=true&partner=Chris&opt[partner]=like">Chris</a>',
            $view->partnerAsLinks()
        );
    }

    public function testNotesAndTrainingPartnersAreEscaped(): void
    {
        $view = $this->context([
            ActivityEntity::PARTNER => '<img src=x>',
            ActivityEntity::NOTES => "<script>alert('x')</script>\nSecond line",
        ], [])->dataview();

        $this->assertSame('&lt;img src=x&gt;', $view->partner());
        $this->assertStringEndsWith('>&lt;img src=x&gt;</a>', $view->partnerAsLinks());
        $this->assertSame("&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;<br />\nSecond line", $view->notes());
    }

    public function testDatasetFormattingUsesTheOwnersSettingsAcrossAccounts(): void
    {
        $activity = [
            'id' => 42,
            'sportid' => 7,
            'time' => gmmktime(12, 0, 0, 1, 4, 2024),
            's' => 1800,
            'distance' => 5.0,
            'pulse_avg' => 160,
            'cadence' => 85,
            'kcal' => 100,
            'stride_length' => 98,
            'temperature' => 20.0,
            'humidity' => 50.0,
            'wind_speed' => 10.0,
            'vo2max' => 40.0,
            'vo2max_with_elevation' => 50.0,
            'use_vo2max' => 1,
        ];
        $owner = $this->context($activity, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'general.ENERGY_UNIT' => 'kJ',
            'general.TEMPERATURE_UNIT' => '°F',
            'general.HEART_RATE_UNIT' => 'hfres',
            'general.RUNNINGSPORT' => '7',
            'general.WEEK_START' => '0',
            'activity-view.TRAINING_DECIMALS' => '2',
            'data.HF_MAX' => '200',
            'data.HF_REST' => '40',
            'data.VO2MAX_CORRECTOR' => '1.2',
            'data.VO2MAX_FORM' => '60',
            'vo2max.VO2MAX_USE_CORRECTION_FOR_ELEVATION' => 'true',
        ]);
        $viewer = $this->context($activity, [
            'general.DISTANCE_UNIT_SYSTEM' => 'metric',
            'general.ENERGY_UNIT' => 'kcal',
            'general.TEMPERATURE_UNIT' => '°C',
            'general.HEART_RATE_UNIT' => 'bpm',
            'general.RUNNINGSPORT' => '8',
            'general.WEEK_START' => '1',
            'activity-view.TRAINING_DECIMALS' => '1',
            'data.HF_MAX' => '180',
            'data.HF_REST' => '60',
            'data.VO2MAX_CORRECTOR' => '1.0',
            'data.VO2MAX_FORM' => '50',
            'vo2max.VO2MAX_USE_CORRECTION_FOR_ELEVATION' => 'false',
        ]);

        $ownerView = $owner->dataview();
        $viewerView = $viewer->dataview();
        $this->assertSame(ActivityDataview::class, $ownerView::class);
        $this->assertSame(ActivityLinker::class, $owner->linker()::class);
        $this->assertSame('3.11&nbsp;mi', $ownerView->distance());
        $this->assertStringEndsWith('&nbsp;km', $viewerView->distance());
        $this->assertSame('75&nbsp;%', $ownerView->hrAvg()->string());
        $this->assertSame('160&nbsp;bpm', $viewerView->hrAvg()->string());
        $this->assertSame(200, $ownerView->hrAvg()->getHRmax());
        $this->assertSame(180, $viewerView->hrAvg()->getHRmax());
        $this->assertSame('170&nbsp;spm', $ownerView->cadence()->asString());
        $this->assertSame('85&nbsp;rpm', $viewerView->cadence()->asString());
        $this->assertSame('kJ', $ownerView->energy()->unit());
        $this->assertSame('kcal', $viewerView->energy()->unit());
        $this->assertSame('419&nbsp;kJ', $ownerView->energy()->string());
        $this->assertSame('100&nbsp;kcal', $viewerView->energy()->string());
        $this->assertSame('3.2&nbsp;ft', $ownerView->strideLength()->string());
        $this->assertSame('0.98&nbsp;m', $viewerView->strideLength()->string());
        $this->assertEqualsWithDelta(68.0, $ownerView->temperature()->valueInPreferredUnit(), 0.0001);
        $this->assertEqualsWithDelta(20.0, $viewerView->temperature()->valueInPreferredUnit(), 0.0001);
        $this->assertSame('°F', $ownerView->heatIndex()->unit());
        $this->assertSame('°C', $viewerView->heatIndex()->unit());
        $this->assertSame('°F', $ownerView->windChillFactor()->unit());
        $this->assertSame('°C', $viewerView->windChillFactor()->unit());
        $this->assertEqualsWithDelta(50.0, $ownerView->usedVO2maxValue(), 0.0001);
        $this->assertEqualsWithDelta(40.0, $viewerView->usedVO2maxValue(), 0.0001);
        $this->assertEqualsWithDelta(60.0, $ownerView->vo2max()->exactValue(), 0.0001);
        $this->assertEqualsWithDelta(40.0, $viewerView->vo2max()->exactValue(), 0.0001);
        $this->assertStringContainsString('fa-arrow-right', $ownerView->effectiveVO2maxIcon());
        $this->assertStringContainsString('fa-arrow-down', $viewerView->effectiveVO2maxIcon());
        $this->assertStringContainsString('start=' . gmmktime(0, 0, 0, 12, 31, 2023), $owner->linker()->weekLink('Week'));
        $this->assertStringContainsString('start=' . gmmktime(0, 0, 0, 1, 1, 2024), $viewer->linker()->weekLink('Week'));
        $this->assertSame('3.11&nbsp;mi', $ownerView->distance());
        $this->assertSame('75&nbsp;%', $ownerView->hrAvg()->string());
        $this->assertSame(360, $ownerView->paceInSecondsPerKilometer());
        $this->assertSame($ownerView->duration(), $ownerView->duration());
    }

    public function testDatasetUsesExplicitViewSettingsForUnitsAndCalendarLinks(): void
    {
        $translator = new FakeTranslator();
        $settings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'general.TEMPERATURE_UNIT' => '°F',
            'general.WEEK_START' => '0',
            'activity-view.TRAINING_DECIMALS' => '2',
        ]));
        $context = new DatasetContext([
            'id' => 42,
            'time' => gmmktime(12, 0, 0, 1, 4, 2024),
            'distance' => 5.0,
            'temperature' => 20.0,
        ], $translator, $this->createStub(DatasetMetadataProvider::class), configuration: new RunalyzeConfigurationList($translator), settings: $settings);

        $this->assertSame('3.11&nbsp;mi', $context->dataview()->distance());
        $this->assertSame('68&nbsp;°F', $context->weather()->temperature()->string());
        $this->assertSame('68&nbsp;°F', $context->activity()->weather()->temperature()->string());
        $this->assertStringContainsString('start=' . gmmktime(0, 0, 0, 12, 31, 2023), $context->linker()->weekLink('Week'));

        $context->setActivityData([
            'id' => 43,
            'distance' => 10.0,
            'temperature' => 20.0,
        ]);

        $this->assertSame('6.21&nbsp;mi', $context->dataview()->distance());
        $this->assertSame('68&nbsp;°F', $context->weather()->temperature()->string());
    }

    public function testDatasetWithoutConfigurationUsesIndependentDefaults(): void
    {
        $translator = new FakeTranslator();
        $context = new DatasetContext([
            'id' => 42,
            'distance' => 5.0,
            'temperature' => 20.0,
            'vo2max' => 40.0,
        ], $translator, $this->createStub(DatasetMetadataProvider::class));

        $this->assertStringEndsWith('&nbsp;km', $context->dataview()->distance());
        $this->assertSame('20&nbsp;°C', $context->weather()->temperature()->string());
        $this->assertEqualsWithDelta(40.0, $context->dataview()->vo2max()->exactValue(), PHP_FLOAT_EPSILON);
    }

    public function testRaceResultDatasetDistanceUsesTheAccountsUnitsAndPrecision(): void
    {
        $activity = [
            'id' => 42,
            'sportid' => 7,
            'distance' => 10.1,
            'race_name' => 'Race',
            'official_distance' => 10.0,
            'official_time' => 2400,
        ];
        $imperial = $this->context($activity, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'activity-view.TRAINING_DECIMALS' => '2',
        ]);
        $metric = $this->context($activity, [
            'general.DISTANCE_UNIT_SYSTEM' => 'metric',
            'activity-view.TRAINING_DECIMALS' => '1',
        ]);
        $key = new RaceResultKey(new FakeTranslator());

        $this->assertStringContainsString('6.21&nbsp;mi', $key->stringFor($imperial));
        $this->assertMatchesRegularExpression('/10[,.]0&nbsp;km/', $key->stringFor($metric));
        $this->assertStringContainsString('6.21&nbsp;mi', $key->stringFor($imperial));
    }

    public function testMissingValuesDoNotRequireLegacyConfiguration(): void
    {
        $view = $this->context([
            'id' => 42,
            'sportid' => 7,
        ], [
            'general.TEMPERATURE_UNIT' => '°F',
            'general.RUNNINGSPORT' => '7',
        ])->dataview();

        $this->assertSame('', $view->distanceWithoutEmptyDecimals());
        $this->assertSame(0, $view->cadence()->value());
        $this->assertSame(0, $view->strideLength()->centimeter());
        $this->assertNull($view->hrAvg()->inBPM());
        $this->assertNull($view->temperature()->value());
        $this->assertTrue($view->heatIndex()->isUnknown());
        $this->assertSame('°F', $view->heatIndex()->unit());
        $this->assertSame('', $view->effectiveVO2maxIcon());
    }

    public function testTrainingMetricsUseTheActivitySettings(): void
    {
        $missing = $this->context([
            'id' => 42,
        ], [])->dataview();
        $this->assertSame('', $missing->fitTrainingEffect());
        $this->assertSame('', $missing->fitAnaerobicTrainingEffect());
        $this->assertSame('', $missing->fitPerformanceCondition());
        $this->assertSame('', $missing->fitPerformanceConditionStart());
        $this->assertSame('', $missing->fitPerformanceConditionEnd());
        $this->assertSame('', $missing->groundcontactBalance());
        $this->assertSame('', $missing->verticalRatio());

        $view = $this->context([
            'id' => 42,
            'fit_training_effect' => 3.2,
            'fit_anaerobic_training_effect' => 1.4,
            'fit_performance_condition' => 103,
            'fit_performance_condition_end' => 97,
            'groundcontact_balance' => 5100,
            'vertical_ratio' => 82,
        ], [])->dataview();

        $this->assertSame('3.2', $view->fitTrainingEffect());
        $this->assertSame('1.4', $view->fitAnaerobicTrainingEffect());
        $this->assertSame('+3', $view->fitPerformanceConditionStart());
        $this->assertSame('-3', $view->fitPerformanceConditionEnd());
        $this->assertSame('+3/-3', $view->fitPerformanceCondition());
        $this->assertSame('51.0L/49.0R&nbsp;%', $view->groundcontactBalance());
        $this->assertSame('8.2&nbsp;%', $view->verticalRatio());
    }

    public function testHeartRateValuesUseTheAccountReserve(): void
    {
        $view = $this->context([
            'id' => 42,
            'pulse_avg' => 160,
            'pulse_avg_active' => 168,
            'pulse_max' => 192,
        ], [
            'general.HEART_RATE_UNIT' => 'hfres',
            'data.HF_MAX' => '200',
            'data.HF_REST' => '40',
        ])->dataview();

        $this->assertSame('75&nbsp;%', $view->hrAvg()->string());
        $this->assertSame('80&nbsp;%', $view->hrAvgActive()->string());
        $this->assertSame('95&nbsp;%', $view->hrMax()->string());
        $this->assertSame($view->hrAvg(), $view->hrAvg());
    }

    public function testElevationUsesAccountUnits(): void
    {
        $activity = [
            'id' => 42,
            'elevation' => 1000,
        ];
        $metric = $this->context($activity, [
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::METRIC,
        ])->dataview();
        $imperial = $this->context($activity, [
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
        ])->dataview();

        $this->assertSame('1.000&nbsp;m', $metric->elevation()->string());
        $this->assertSame('3.281&nbsp;ft', $imperial->elevation()->string());
        $this->assertSame($metric->elevation(), $metric->elevation());
        $this->assertSame('0&nbsp;m', $this->context([
            'id' => 42,
        ], [])->dataview()->elevation()->string());
    }

    public function testWindChillRejectsUnknownWeather(): void
    {
        $view = $this->context([
            'id' => 42,
        ], [])->dataview();

        $this->expectException(InvalidArgumentException::class);
        $view->windChillFactor();
    }

    public function testWeatherForExternalActivityUsesAccountUnits(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityEntity([
            'id' => 42,
            'sportid' => 7,
            's' => 1800,
            'distance' => 5.0,
            'temperature' => 20.0,
            'wind_speed' => 10.0,
            'wind_deg' => 180,
            'humidity' => 50.0,
            'pressure' => 1025.0,
            'weatherid' => WeatherConditionProfile::SUNNY,
            'weather_source' => Sources::METEOSTAT_NET,
        ], $translator);
        $metric = $this->context($activity, [
            'general.TEMPERATURE_UNIT' => TemperatureUnit::CELSIUS,
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::METRIC,
        ]);
        $imperial = $this->context($activity, [
            'general.TEMPERATURE_UNIT' => TemperatureUnit::FAHRENHEIT,
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
        ]);

        $temperatureKey = new TemperatureKey($translator);
        $windKey = new WindKey($translator);
        $weatherKey = new WeatherKey($translator);

        $this->assertSame('20&nbsp;°C', $temperatureKey->stringFor($metric));
        $this->assertSame('68&nbsp;°F', $temperatureKey->stringFor($imperial));
        $this->assertStringContainsString('10&nbsp;km/h', $windKey->stringFor($metric));
        $this->assertStringContainsString('6&nbsp;mph', $windKey->stringFor($imperial));
        $this->assertStringContainsString('20&nbsp;°C', $weatherKey->stringFor($metric));
        $this->assertStringContainsString('68&nbsp;°F', $weatherKey->stringFor($imperial));
        $this->assertStringContainsString('6&nbsp;mph', $weatherKey->stringFor($imperial));
        $this->assertSame(Sources::METEOSTAT_NET, $imperial->dataview()->weather()->source());
        $this->assertEqualsWithDelta(10.0, $imperial->dataview()->weather()->windSpeed()->inKilometerPerHour(), PHP_FLOAT_EPSILON);
        $this->assertSame('°F', $imperial->dataview()->heatIndex()->unit());
        $this->assertSame('°F', $imperial->dataview()->windChillFactor()->unit());
        $this->assertSame('20&nbsp;°C', $temperatureKey->stringFor($metric));
    }

    public function testWeatherPresentationKeepsCachedEntityMeasurementsAndDoesNotMutateThem(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityEntity([
            'id' => 42,
            'temperature' => 20.0,
            'wind_speed' => 10.0,
            'humidity' => 50.0,
            'weatherid' => WeatherConditionProfile::SUNNY,
            'weather_source' => Sources::METEOSTAT_NET,
        ], $translator, new TemperatureUnit($translator, TemperatureUnit::CELSIUS), new DistanceUnitSystem($translator, DistanceUnitSystem::METRIC));
        $original = $activity->weather();
        $original->temperature()->set(25.0);
        $original->windSpeed()->setKilometerPerHour(16.0);
        $original->humidity()->set(60.0);
        $view = $this->context($activity, [
            'general.TEMPERATURE_UNIT' => TemperatureUnit::FAHRENHEIT,
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
        ])->dataview();

        $presentation = $view->weather();

        $this->assertNotSame($original, $presentation);
        $this->assertSame('77&nbsp;°F', $presentation->temperature()->string());
        $this->assertSame('10&nbsp;mph', $presentation->windSpeed()->string());
        $this->assertEqualsWithDelta(60.0, $presentation->humidity()->value(), 0.0001);
        $this->assertSame(WeatherConditionProfile::SUNNY, $presentation->condition()->id());
        $this->assertSame(Sources::METEOSTAT_NET, $presentation->source());

        $presentation->temperature()->set(40.0);
        $presentation->windSpeed()->setKilometerPerHour(50.0);
        $presentation->humidity()->set(80.0);

        $this->assertSame($original, $activity->weather());
        $this->assertSame('25&nbsp;°C', $original->temperature()->string());
        $this->assertSame('16&nbsp;km/h', $original->windSpeed()->string());
        $this->assertEqualsWithDelta(60.0, $original->humidity()->value(), 0.0001);
        $this->assertSame('77&nbsp;°F', $view->temperature()->string());
    }

    public function testExplicitZeroVo2maxFactorRemainsIndependentOfOtherAccounts(): void
    {
        $activity = [
            'id' => 42,
            'vo2max' => 40.0,
            'use_vo2max' => 1,
        ];
        $other = $this->context($activity, [
            'data.VO2MAX_CORRECTOR' => '1.5',
        ])->dataview();
        $zero = $this->context($activity, [
            'data.VO2MAX_CORRECTOR' => '0.0',
        ])->dataview();
        $default = $this->context($activity, [])->dataview();

        $this->assertEqualsWithDelta(60.0, $other->vo2max()->exactValue(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $zero->vo2max()->exactValue(), PHP_FLOAT_EPSILON);
        $this->assertSame('', $zero->effectiveVO2maxIcon());
        $this->assertEqualsWithDelta(40.0, $default->vo2max()->exactValue(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(60.0, $other->vo2max()->exactValue(), PHP_FLOAT_EPSILON);
    }

    public function testTrainingBenefitAndFeelingOfTheDevice(): void
    {
        $view = $this->context([
            ActivityEntity::FIT_TRAINING_EFFECT_BENEFIT => 4,
            ActivityEntity::FIT_SELF_ELEVATION_FEELING => 5,
        ], [])->dataview();

        $this->assertSame('<span style="color:#f27019;">Threshold</span>', $view->fitTrainingEffectBenefit());
        $this->assertSame('5 Very strong 😀', $view->selfEvaluationFeeling());
    }

    public function testMissingOrUnknownTrainingBenefitAndFeelingAreEmpty(): void
    {
        $missing = $this->context([
            'id' => 42,
        ], [])->dataview();
        $unknown = $this->context([
            ActivityEntity::FIT_TRAINING_EFFECT_BENEFIT => 8,
            ActivityEntity::FIT_SELF_ELEVATION_FEELING => 6,
        ], [])->dataview();

        $this->assertSame('', $missing->fitTrainingEffectBenefit());
        $this->assertSame('', $missing->selfEvaluationFeeling());
        $this->assertSame('', $unknown->fitTrainingEffectBenefit());
        $this->assertSame('', $unknown->selfEvaluationFeeling());
    }

    /**
     * @param array<string, mixed>|ActivityEntity $activity
     * @param array<string, mixed> $variables
     */
    private function context(array|ActivityEntity $activity, array $variables): DatasetContext
    {
        $translator = new FakeTranslator();
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')->willReturn(new SportEntity([
            'id' => 7,
            'name' => 'Running',
            'img' => 'fa-running',
            'outside' => 1,
        ]));

        return new DatasetContext($activity, $translator, $metadata, configuration: new RunalyzeConfigurationList($translator, $variables));
    }
}
