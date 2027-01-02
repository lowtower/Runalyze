<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity;

use App\Component\Activity\AccountActivityViewSettings;
use App\Component\Activity\ActivityDataview;
use App\Component\Activity\ActivityLinker;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Weather\WeatherCondition;
use App\Component\Activity\Weather\WeatherSource;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Configuration\Parameter\TemperatureUnit;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Dataset\Column\RaceResult as RaceResultKey;
use App\Component\Dataset\Column\Temperature as TemperatureKey;
use App\Component\Dataset\Column\Weather as WeatherKey;
use App\Component\Dataset\Column\Wind as WindKey;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetMetadataProvider;
use App\Component\Sport\SportDetails;
use App\Tests\Fake\FakeTranslator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class ActivityDataviewTest extends TestCase
{
    use RendersTemplatesTrait;

    #[TestWith([10.0, 120.0, 1.2, "1.2\u{A0}%"])]
    #[TestWith([10.0, 0.0, 0.0, "0\u{A0}%"])]
    #[TestWith([0.0, 120.0, null, '-'])]
    #[TestWith([null, 120.0, null, '-'])]
    public function testGradientNeedsADistance(?float $distance, float $elevation, ?float $gradient, string $text): void
    {
        $view = $this->context([
            ActivityDetails::DISTANCE => $distance,
            ActivityDetails::ELEVATION => $elevation,
        ], [])->dataview();

        $this->assertSame($gradient, $view->gradient());
        $this->assertSame($text, $view->gradientInPercent());
    }

    #[TestWith([0, 0, ''])]
    #[TestWith([12, 34, '12:34'])]
    public function testDaytimeOmitsMidnight(int $hour, int $minute, string $expected): void
    {
        $view = $this->context([
            ActivityDetails::TIMESTAMP => gmmktime($hour, $minute, 0, 1, 4, 2024),
        ], [])->dataview();

        $this->assertSame($expected, $view->daytime());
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
        $this->assertSame("3.11\u{A0}mi", $ownerView->distance());
        $this->assertStringEndsWith("\u{A0}km", $viewerView->distance());
        $this->assertSame("75\u{A0}%", $ownerView->hrAvg()->string());
        $this->assertSame("160\u{A0}bpm", $viewerView->hrAvg()->string());
        $this->assertSame(200, $ownerView->hrAvg()->getHRmax());
        $this->assertSame(180, $viewerView->hrAvg()->getHRmax());
        $this->assertSame("170\u{A0}spm", $ownerView->cadence()->asString());
        $this->assertSame("85\u{A0}rpm", $viewerView->cadence()->asString());
        $this->assertSame('kJ', $ownerView->energy()->unit());
        $this->assertSame('kcal', $viewerView->energy()->unit());
        $this->assertSame("419\u{A0}kJ", $ownerView->energy()->string());
        $this->assertSame("100\u{A0}kcal", $viewerView->energy()->string());
        $this->assertSame("3.2\u{A0}ft", $ownerView->strideLength()->string());
        $this->assertSame("0.98\u{A0}m", $viewerView->strideLength()->string());
        $this->assertEqualsWithDelta(68.0, $ownerView->temperature()->valueInPreferredUnit(), 0.0001);
        $this->assertEqualsWithDelta(20.0, $viewerView->temperature()->valueInPreferredUnit(), 0.0001);
        $this->assertSame('°F', $ownerView->heatIndex()->unit());
        $this->assertSame('°C', $viewerView->heatIndex()->unit());
        $this->assertSame('°F', $ownerView->windChillFactor()->unit());
        $this->assertSame('°C', $viewerView->windChillFactor()->unit());
        $this->assertEqualsWithDelta(50.0, $ownerView->usedVO2maxValue(), 0.0001);
        $this->assertEqualsWithDelta(40.0, $viewerView->usedVO2maxValue(), 0.0001);
        $this->assertSame('60.00', $ownerView->vo2max());
        $this->assertSame('40.00', $viewerView->vo2max());
        $this->assertStringContainsString('fa-arrow-right', $ownerView->effectiveVO2maxIcon());
        $this->assertStringContainsString('fa-arrow-down', $viewerView->effectiveVO2maxIcon());
        $this->assertStringContainsString('start=' . gmmktime(0, 0, 0, 12, 31, 2023), $owner->linker()->weekLink('Week'));
        $this->assertStringContainsString('start=' . gmmktime(0, 0, 0, 1, 1, 2024), $viewer->linker()->weekLink('Week'));
        $this->assertSame("3.11\u{A0}mi", $ownerView->distance());
        $this->assertSame("75\u{A0}%", $ownerView->hrAvg()->string());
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

        $this->assertSame("3.11\u{A0}mi", $context->dataview()->distance());
        $this->assertSame("68\u{A0}°F", $context->weather()->temperature()->string());
        $this->assertSame("68\u{A0}°F", $context->activity()->weather()->temperature()->string());
        $this->assertStringContainsString('start=' . gmmktime(0, 0, 0, 12, 31, 2023), $context->linker()->weekLink('Week'));

        $context->setActivityData([
            'id' => 43,
            'distance' => 10.0,
            'temperature' => 20.0,
        ]);

        $this->assertSame("6.21\u{A0}mi", $context->dataview()->distance());
        $this->assertSame("68\u{A0}°F", $context->weather()->temperature()->string());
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

        $this->assertStringEndsWith("\u{A0}km", $context->dataview()->distance());
        $this->assertSame("20\u{A0}°C", $context->weather()->temperature()->string());
        $this->assertSame('40.00', $context->dataview()->vo2max());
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

        $this->assertStringContainsString("6.21\u{A0}mi", $this->renderCell($key->contentFor($imperial)));
        $this->assertMatchesRegularExpression("/10[,.]0\u{A0}km/", $this->renderCell($key->contentFor($metric)));
        $this->assertStringContainsString("6.21\u{A0}mi", $this->renderCell($key->contentFor($imperial)));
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
        $this->assertSame("51.0L/49.0R\u{A0}%", $view->groundcontactBalance());
        $this->assertSame("8.2\u{A0}%", $view->verticalRatio());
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

        $this->assertSame("75\u{A0}%", $view->hrAvg()->string());
        $this->assertSame("80\u{A0}%", $view->hrAvgActive()->string());
        $this->assertSame("95\u{A0}%", $view->hrMax()->string());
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

        $this->assertSame("1.000\u{A0}m", $metric->elevation()->string());
        $this->assertSame("3.281\u{A0}ft", $imperial->elevation()->string());
        $this->assertSame($metric->elevation(), $metric->elevation());
        $this->assertSame("0\u{A0}m", $this->context([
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
        $activity = new ActivityDetails([
            'id' => 42,
            'sportid' => 7,
            's' => 1800,
            'distance' => 5.0,
            'temperature' => 20.0,
            'wind_speed' => 10.0,
            'wind_deg' => 180,
            'humidity' => 50.0,
            'pressure' => 1025.0,
            'weatherid' => WeatherCondition::Sunny->value,
            'weather_source' => WeatherSource::MeteostatNet->value,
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

        $this->assertSame("20\u{A0}°C", $temperatureKey->contentFor($metric));
        $this->assertSame("68\u{A0}°F", $temperatureKey->contentFor($imperial));
        $this->assertStringContainsString("10\u{A0}km/h", $this->renderCell($windKey->contentFor($metric)));
        $this->assertStringContainsString("6\u{A0}mph", $this->renderCell($windKey->contentFor($imperial)));
        $this->assertStringContainsString("20\u{A0}°C", $this->renderCell($weatherKey->contentFor($metric)));
        $this->assertStringContainsString("68\u{A0}°F", $this->renderCell($weatherKey->contentFor($imperial)));
        $this->assertStringContainsString("6\u{A0}mph", $this->renderCell($weatherKey->contentFor($imperial)));
        $this->assertSame(WeatherSource::MeteostatNet, $imperial->dataview()->weather()->source());
        $this->assertEqualsWithDelta(10.0, $imperial->dataview()->weather()->windSpeed()->inKilometerPerHour(), PHP_FLOAT_EPSILON);
        $this->assertSame('°F', $imperial->dataview()->heatIndex()->unit());
        $this->assertSame('°F', $imperial->dataview()->windChillFactor()->unit());
        $this->assertSame("20\u{A0}°C", $temperatureKey->contentFor($metric));
    }

    public function testWeatherPresentationKeepsCachedEntityMeasurementsAndDoesNotMutateThem(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityDetails([
            'id' => 42,
            'temperature' => 20.0,
            'wind_speed' => 10.0,
            'humidity' => 50.0,
            'weatherid' => WeatherCondition::Sunny->value,
            'weather_source' => WeatherSource::MeteostatNet->value,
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
        $this->assertSame("77\u{A0}°F", $presentation->temperature()->string());
        $this->assertSame("10\u{A0}mph", $presentation->windSpeed()->string());
        $this->assertEqualsWithDelta(60.0, $presentation->humidity()->value(), 0.0001);
        $this->assertSame(WeatherCondition::Sunny, $presentation->condition());
        $this->assertSame(WeatherSource::MeteostatNet, $presentation->source());

        $presentation->temperature()->set(40.0);
        $presentation->windSpeed()->setKilometerPerHour(50.0);
        $presentation->humidity()->set(80.0);

        $this->assertSame($original, $activity->weather());
        $this->assertSame("25\u{A0}°C", $original->temperature()->string());
        $this->assertSame("16\u{A0}km/h", $original->windSpeed()->string());
        $this->assertEqualsWithDelta(60.0, $original->humidity()->value(), 0.0001);
        $this->assertSame("77\u{A0}°F", $view->temperature()->string());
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

        $this->assertSame('60.00', $other->vo2max());
        $this->assertSame('0.00', $zero->vo2max());
        $this->assertSame('', $zero->effectiveVO2maxIcon());
        $this->assertSame('40.00', $default->vo2max());
        $this->assertSame('60.00', $other->vo2max());
    }

    #[TestWith([250, 'color-mix(in oklab, var(--color-warning) 50%, var(--color-success))'])]
    #[TestWith([1500, 'color-mix(in oklab, var(--color-error) 100%, var(--color-warning))'])]
    public function testHrvScoreShowsItsValueNextToTheColoredMarker(int $score, string $color): void
    {
        $view = $this->context([
            ActivityDetails::FIT_HRV_ANALYSIS => $score,
        ], [])->dataview();

        $this->assertSame(
            '<span data-runalyze-tooltip title="HRV score"><i class="fa fa-fw fa-dot-circle" aria-hidden="true" style="color:' . $color . ';"></i>' . "\u{A0}" . $score . '</span>',
            $view->fitHRVscore()
        );
    }

    public function testHrvScoreIsEmptyWithoutAValue(): void
    {
        $this->assertSame('', $this->context([
            'id' => 42,
        ], [])->dataview()->fitHRVscore());
    }

    public function testTrainingBenefitAndFeelingOfTheDevice(): void
    {
        $view = $this->context([
            ActivityDetails::FIT_TRAINING_EFFECT_BENEFIT => 4,
            ActivityDetails::FIT_SELF_ELEVATION_FEELING => 5,
        ], [])->dataview();

        $this->assertSame('<span style="color:var(--color-warning);">Threshold</span>', $view->fitTrainingEffectBenefit());
        $this->assertSame('5 Very strong 😀', $view->selfEvaluationFeeling());
    }

    public function testMissingOrUnknownTrainingBenefitAndFeelingAreEmpty(): void
    {
        $missing = $this->context([
            'id' => 42,
        ], [])->dataview();
        $unknown = $this->context([
            ActivityDetails::FIT_TRAINING_EFFECT_BENEFIT => 8,
            ActivityDetails::FIT_SELF_ELEVATION_FEELING => 6,
        ], [])->dataview();

        $this->assertSame('', $missing->fitTrainingEffectBenefit());
        $this->assertSame('', $missing->selfEvaluationFeeling());
        $this->assertSame('', $unknown->fitTrainingEffectBenefit());
        $this->assertSame('', $unknown->selfEvaluationFeeling());
    }

    /**
     * @param array<string, mixed>|ActivityDetails $activity
     * @param array<string, mixed> $variables
     */
    private function context(array|ActivityDetails $activity, array $variables): DatasetContext
    {
        $translator = new FakeTranslator();
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')->willReturn(new SportDetails(id: 7, name: 'Running', iconClass: 'fa-running', isOutside: true));

        return new DatasetContext($activity, $translator, $metadata, configuration: new RunalyzeConfigurationList($translator, $variables));
    }
}
