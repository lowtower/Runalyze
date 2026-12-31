<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Data;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Weather\WeatherCondition;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;

final class ActivityDetailsTest extends \PHPUnit\Framework\TestCase
{
    public function testEmptyObject(): void
    {
        $A = new ActivityDetails([], new FakeTranslator());

        $this->assertNull($A->id());
        $this->assertNull($A->timezoneOffset());

        $this->assertTrue($A->weather()->isEmpty());
        $this->assertTrue($A->weather()->temperature()->isEmpty());
        $this->assertSame(WeatherCondition::Unknown, $A->weather()->condition());
        $this->assertTrue($A->weather()->humidity()->isUnknown());
        $this->assertTrue($A->weather()->pressure()->isUnknown());
        $this->assertTrue($A->weather()->windDegree()->isUnknown());
        $this->assertTrue($A->weather()->windSpeed()->isUnknown());

        $this->assertTrue($A->splits()->isEmpty());
        $this->assertSame([], $A->partners());
    }

    public function testEmptyWeatherValues(): void
    {
        $A = new ActivityDetails([
            ActivityDetails::TEMPERATURE => null,
            ActivityDetails::WINDDEG => null,
            ActivityDetails::WINDSPEED => null,
            ActivityDetails::PRESSURE => null,
            ActivityDetails::HUMIDITY => null,
        ], new FakeTranslator());
        $B = new ActivityDetails([
            ActivityDetails::TEMPERATURE => '',
            ActivityDetails::WINDDEG => '',
            ActivityDetails::WINDSPEED => '',
            ActivityDetails::PRESSURE => '',
            ActivityDetails::HUMIDITY => '',
        ], new FakeTranslator());

        $this->assertTrue($A->weather()->temperature()->isEmpty());
        $this->assertTrue($B->weather()->temperature()->isEmpty());
        $this->assertTrue($A->weather()->windDegree()->isUnknown());
        $this->assertTrue($B->weather()->windDegree()->isUnknown());
        $this->assertTrue($A->weather()->windSpeed()->isUnknown());
        $this->assertTrue($B->weather()->windSpeed()->isUnknown());
        $this->assertTrue($A->weather()->pressure()->isUnknown());
        $this->assertTrue($B->weather()->pressure()->isUnknown());
        $this->assertTrue($A->weather()->humidity()->isUnknown());
        $this->assertTrue($B->weather()->humidity()->isUnknown());
    }

    public function testActivityKnowsItsId(): void
    {
        $this->assertSame(42, new ActivityDetails([
            'id' => '42',
        ], new FakeTranslator())->id());
    }

    public function testClonedActivityHasItsOwnSplitsAndWeather(): void
    {
        $activity = new ActivityDetails([
            ActivityDetails::SPLITS => '1.000|5:00',
        ], new FakeTranslator());
        $splits = $activity->splits();
        $weather = $activity->weather();
        $copy = clone $activity;

        $copy->splits()[0]->setDistance(2.0);

        $this->assertSame('1.000|5:00', $splits->toString());
        $this->assertSame('2.000|5:00', $copy->splits()->toString());
        $this->assertNotSame($weather, $copy->weather());
    }

    public function testIsNight(): void
    {
        $UnknownActivity = new ActivityDetails([], new FakeTranslator());
        $this->assertEquals(false, $UnknownActivity->isNight());

        $IsNotNight = new ActivityDetails([
            ActivityDetails::IS_NIGHT => false,
        ], new FakeTranslator());
        $this->assertEquals(false, $IsNotNight->isNight());

        $IsNight = new ActivityDetails([
            ActivityDetails::IS_NIGHT => true,
        ], new FakeTranslator());
        $this->assertEquals(true, $IsNight->isNight());
    }

    #[DataProvider('provideNullableNumericGetters')]
    public function testNullableGetterReturnsNullWhenUnderlyingValueIsNull(string $method, string $key, string $nonNullValue, int|float $expected): void
    {
        $Entity = new ActivityDetails([
            $key => null,
        ], new FakeTranslator());

        $this->assertNull($Entity->{$method}());
    }

    #[DataProvider('provideNullableNumericGetters')]
    public function testNullableGetterCastsNonNullValueCorrectly(string $method, string $key, string $nonNullValue, int|float $expected): void
    {
        $Entity = new ActivityDetails([
            $key => $nonNullValue,
        ], new FakeTranslator());

        $this->assertSame($expected, $Entity->{$method}());
    }

    /**
     * @return \Iterator<string, array<(float|int|string)>>
     */
    public static function provideNullableNumericGetters(): \Iterator
    {
        // int-returning (39)
        yield 'energy' => ['energy', ActivityDetails::ENERGY, '250', 250];
        yield 'energyInRest' => ['energyInRest', ActivityDetails::ENERGY_REST, '50', 50];
        yield 'hrAvg' => ['hrAvg', ActivityDetails::HR_AVG, '140', 140];
        yield 'hrMax' => ['hrMax', ActivityDetails::HR_MAX, '180', 180];
        yield 'hrAvgActive' => ['hrAvgActive', ActivityDetails::HR_AVG_ACTIVE, '145', 145];
        yield 'maxHrUser' => ['maxHrUser', ActivityDetails::MAX_HR_USER, '190', 190];
        yield 'fitRecoveryTime' => ['fitRecoveryTime', ActivityDetails::FIT_RECOVERY_TIME, '30', 30];
        yield 'fitHRVscore' => ['fitHRVscore', ActivityDetails::FIT_HRV_ANALYSIS, '5', 5];
        yield 'fitTrainingEffectBenefit' => ['fitTrainingEffectBenefit', ActivityDetails::FIT_TRAINING_EFFECT_BENEFIT, '3', 3];
        yield 'fitPerformanceCondition' => ['fitPerformanceCondition', ActivityDetails::FIT_PERFORMANCE_CONDITION, '2', 2];
        yield 'fitPerformanceConditionEnd' => ['fitPerformanceConditionEnd', ActivityDetails::FIT_PERFORMANCE_CONDITION_END, '4', 4];
        yield 'fitLactateThresholdHR' => ['fitLactateThresholdHR', ActivityDetails::FIT_LACTATE_THRESHOLD_HR, '165', 165];
        yield 'fitTotalAscent' => ['fitTotalAscent', ActivityDetails::FIT_TOTAL_ASCENT, '500', 500];
        yield 'fitTotalDescent' => ['fitTotalDescent', ActivityDetails::FIT_TOTAL_DESCENT, '480', 480];
        yield 'fitSelfEvaluationFeeling' => ['fitSelfEvaluationFeeling', ActivityDetails::FIT_SELF_ELEVATION_FEELING, '2', 2];
        yield 'fitSelfEvaluationPerceivedEffort' => ['fitSelfEvaluationPerceivedEffort', ActivityDetails::FIT_SELF_ELEVATION_PERCEIVED_EFFORT, '5', 5];
        yield 'fitLoadPeak' => ['fitLoadPeak', ActivityDetails::FIT_LOAD_PEAK, '100', 100];
        yield 'fitRunTime' => ['fitRunTime', ActivityDetails::FIT_RUN_TIME, '3000', 3000];
        yield 'fitWalkTime' => ['fitWalkTime', ActivityDetails::FIT_WALK_TIME, '200', 200];
        yield 'fitStandTime' => ['fitStandTime', ActivityDetails::FIT_STAND_TIME, '60', 60];
        yield 'fitSweatLoss' => ['fitSweatLoss', ActivityDetails::FIT_SWEAT_LOSS, '750', 750];
        yield 'avgRespirationRate' => ['avgRespirationRate', ActivityDetails::AVG_RESPIRATION_RATE, '18', 18];
        yield 'maxRespirationRate' => ['maxRespirationRate', ActivityDetails::MAX_RESPIRATION_RATE, '35', 35];
        yield 'rpe' => ['rpe', ActivityDetails::RPE, '7', 7];
        yield 'trimp' => ['trimp', ActivityDetails::TRIMP, '120', 120];
        yield 'cadence' => ['cadence', ActivityDetails::CADENCE, '180', 180];
        yield 'power' => ['power', ActivityDetails::POWER, '250', 250];
        yield 'strideLength' => ['strideLength', ActivityDetails::STRIDE_LENGTH, '120', 120];
        yield 'totalStrokes' => ['totalStrokes', ActivityDetails::TOTAL_STROKES, '40', 40];
        yield 'swolf' => ['swolf', ActivityDetails::SWOLF, '35', 35];
        yield 'totalCycles' => ['totalCycles', ActivityDetails::TOTAL_CYCLES, '20', 20];
        yield 'groundcontact' => ['groundcontact', ActivityDetails::GROUNDCONTACT, '250', 250];
        yield 'verticalOscillation' => ['verticalOscillation', ActivityDetails::VERTICAL_OSCILLATION, '90', 90];
        yield 'groundContactBalance' => ['groundContactBalance', ActivityDetails::GROUNDCONTACT_BALANCE, '5000', 5000];
        yield 'verticalRatio' => ['verticalRatio', ActivityDetails::VERTICAL_RATIO, '75', 75];
        yield 'footstrikeTypeLeft' => ['footstrikeTypeLeft', ActivityDetails::AVG_FOOTSTRIKE_TYPE_LEFT, '2', 2];
        yield 'footstrikeTypeRight' => ['footstrikeTypeRight', ActivityDetails::AVG_FOOTSTRIKE_TYPE_RIGHT, '3', 3];
        yield 'typeid' => ['typeid', ActivityDetails::TYPEID, '7', 7];
        // float-returning (13)
        yield 'vo2maxByHeartRate' => ['vo2maxByHeartRate', ActivityDetails::VO2MAX, '45.5', 45.5];
        yield 'vo2maxByTime' => ['vo2maxByTime', ActivityDetails::VO2MAX_BY_TIME, '46.2', 46.2];
        yield 'vo2maxWithElevation' => ['vo2maxWithElevation', ActivityDetails::VO2MAX_WITH_ELEVATION, '47.0', 47.0];
        yield 'fitVO2maxEstimate' => ['fitVO2maxEstimate', ActivityDetails::FIT_VO2MAX_ESTIMATE, '48.3', 48.3];
        yield 'fitTrainingEffect' => ['fitTrainingEffect', ActivityDetails::FIT_TRAINING_EFFECT, '3.5', 3.5];
        yield 'fitAnaerobicTrainingEffect' => ['fitAnaerobicTrainingEffect', ActivityDetails::FIT_ANAEROBIC_TRAINING_EFFECT, '2.1', 2.1];
        yield 'fitLactateThresholdPace' => ['fitLactateThresholdPace', ActivityDetails::FIT_LACTATE_THRESHOLD_PACE, '3.33', 3.33];
        yield 'impactGsLeft' => ['impactGsLeft', ActivityDetails::AVG_IMPACT_GS_LEFT, '1.2', 1.2];
        yield 'impactGsRight' => ['impactGsRight', ActivityDetails::AVG_IMPACT_GS_RIGHT, '1.3', 1.3];
        yield 'brakingGsLeft' => ['brakingGsLeft', ActivityDetails::AVG_BRAKING_GS_LEFT, '0.8', 0.8];
        yield 'brakingGsRight' => ['brakingGsRight', ActivityDetails::AVG_BRAKING_GS_RIGHT, '0.9', 0.9];
        yield 'pronationExcursionLeft' => ['pronationExcursionLeft', ActivityDetails::AVG_PRONATION_EXCURSION_LEFT, '5.5', 5.5];
        yield 'pronationExcursionRight' => ['pronationExcursionRight', ActivityDetails::AVG_PRONATION_EXCURSION_RIGHT, '6.1', 6.1];
    }

    #[DataProvider('storedPaceGoals')]
    public function testPaceGoalContainsOnlyCompleteSplits(?string $stored, int $expectedSplits): void
    {
        $Entity = new ActivityDetails([
            ActivityDetails::PACE_GOAL => $stored,
        ], new FakeTranslator());

        $this->assertSame(array_fill(0, $expectedSplits, [
            't_s' => 300.0,
            'dist_m' => 1000,
            'pp_t_s' => 310.5,
            'pp_dist_m' => 1000,
        ]), $Entity->paceGoal());
    }

    /**
     * @return iterable<string, array{?string, int}>
     */
    public static function storedPaceGoals(): iterable
    {
        yield 'missing' => [null, 0];
        yield 'number' => ['-1', 0];
        yield 'invalid json' => ['[{', 0];
        yield 'unknown structure' => ['{"foo":"bar"}', 0];
        yield 'incomplete split' => ['[{"t_s":300,"dist_m":1000,"pp_t_s":310.5}]', 0];
        yield 'complete and incomplete split' => ['[{"t_s":300,"dist_m":1000,"pp_t_s":310.5,"pp_dist_m":1000},{"t_s":[]}]', 1];
    }

    /**
     * @param array{keys: list<string>, data: list<array<string, scalar>>}|null $expected
     */
    #[DataProvider('storedAdditionalSplits')]
    public function testAdditionalSplitsContainOnlyUsableValues(?string $stored, ?array $expected): void
    {
        $Entity = new ActivityDetails([
            ActivityDetails::SPLITS_ADDITIONAL => $stored,
        ], new FakeTranslator());

        $this->assertSame($expected, $Entity->splitsAdditional());
    }

    /**
     * @return iterable<string, array{?string, array{keys: list<string>, data: list<array<string, scalar>>}|null}>
     */
    public static function storedAdditionalSplits(): iterable
    {
        yield 'missing' => [null, null];
        yield 'number' => ['5', null];
        yield 'without data' => ['{"keys":["target_hr"]}', null];
        yield 'wrong types' => ['{"keys":"target_hr","data":1}', null];
        yield 'partly invalid' => ['{"keys":["target_hr",1],"data":[{"target_hr":150},{"target_hr":[1]},7]}', [
            'keys' => ['target_hr'],
            'data' => [[
                'target_hr' => 150,
            ], [], []],
        ]];
    }

    public function testImpossibleTrainingEffectsAreUnknown(): void
    {
        $Entity = new ActivityDetails([
            ActivityDetails::FIT_TRAINING_EFFECT => '9.9',
            ActivityDetails::FIT_ANAEROBIC_TRAINING_EFFECT => '5.1',
        ], new FakeTranslator());

        $this->assertNull($Entity->fitTrainingEffect());
        $this->assertNull($Entity->fitAnaerobicTrainingEffect());
    }

    public function testImpossibleHumidityAndWeatherSourceAreUnknown(): void
    {
        $weather = new ActivityDetails([
            ActivityDetails::HUMIDITY => 255,
            ActivityDetails::WEATHER_SOURCE => 255,
        ], new FakeTranslator())->weather();

        $this->assertTrue($weather->humidity()->isUnknown());
        $this->assertFalse($weather->sourceIsKnown());
    }

    public function testFitSweatLossReturnsCastValue(): void
    {
        $Entity = new ActivityDetails([
            ActivityDetails::FIT_SWEAT_LOSS => '750',
        ], new FakeTranslator());

        $this->assertSame(750, $Entity->fitSweatLoss());
    }

    public function testFitSweatLossReturnsNullWhenUnderlyingValueIsNull(): void
    {
        $Entity = new ActivityDetails([
            ActivityDetails::FIT_SWEAT_LOSS => null,
        ], new FakeTranslator());

        $this->assertNull($Entity->fitSweatLoss());
    }

    public function testTextsAreReturnedAsStrings(): void
    {
        $activity = new ActivityDetails([
            ActivityDetails::TITLE => 42,
            ActivityDetails::NOTES => 42,
            ActivityDetails::CREATOR_DETAILS => 42,
            ActivityDetails::FILE_NAME => 42,
        ], new FakeTranslator());

        $this->assertSame('42', $activity->title());
        $this->assertSame('42', $activity->notes());
        $this->assertSame('42', $activity->creatorDetails());
        $this->assertSame('42', $activity->fileName());
        $this->assertNull(new ActivityDetails([], new FakeTranslator())->notes());
    }
}
