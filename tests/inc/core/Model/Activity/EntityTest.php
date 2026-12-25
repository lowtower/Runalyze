<?php

declare(strict_types=1);

namespace Runalyze\Model\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Tests\Fake\FakeTranslator;

final class EntityTest extends \PHPUnit\Framework\TestCase
{
    public function testEmptyObject(): void
    {
        $A = new Entity([], new FakeTranslator());

        $this->assertFalse($A->knowsTimezoneOffset());

        $this->assertTrue($A->weather()->isEmpty());
        $this->assertTrue($A->weather()->temperature()->isEmpty());
        $this->assertTrue($A->weather()->condition()->isUnknown());
        $this->assertTrue($A->weather()->humidity()->isUnknown());
        $this->assertTrue($A->weather()->pressure()->isUnknown());
        $this->assertTrue($A->weather()->windDegree()->isUnknown());
        $this->assertTrue($A->weather()->windSpeed()->isUnknown());

        $this->assertTrue($A->splits()->isEmpty());
        $this->assertTrue($A->partner()->isEmpty());
    }

    public function testEmptyWeatherValues(): void
    {
        $A = new Entity([
            Entity::TEMPERATURE => null,
            Entity::WINDDEG => null,
            Entity::WINDSPEED => null,
            Entity::PRESSURE => null,
            Entity::HUMIDITY => null,
        ], new FakeTranslator());
        $B = new Entity([
            Entity::TEMPERATURE => '',
            Entity::WINDDEG => '',
            Entity::WINDSPEED => '',
            Entity::PRESSURE => '',
            Entity::HUMIDITY => '',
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

    public function testSynchronizationOfWeather(): void
    {
        $A = new Entity([
            Entity::TEMPERATURE => null,
            Entity::WINDDEG => null,
            Entity::WINDSPEED => null,
            Entity::PRESSURE => null,
            Entity::HUMIDITY => null,
        ], new FakeTranslator());
        $A->weather()
            ->temperature()
            ->set(17);
        $A->weather()
            ->windSpeed()
            ->set(10);
        $A->weather()
            ->windDegree()
            ->set(180);
        $A->weather()
            ->humidity()
            ->set(65);
        $A->weather()
            ->pressure()
            ->set(1025);
        $A->synchronize();

        $this->assertEquals(17, $A->get(Entity::TEMPERATURE));
        $this->assertEquals(10, $A->get(Entity::WINDSPEED));
        $this->assertEquals(180, $A->get(Entity::WINDDEG));
        $this->assertEquals(65, $A->get(Entity::HUMIDITY));
        $this->assertEquals(1025, $A->get(Entity::PRESSURE));
    }

    public function testIsNight(): void
    {
        $EmptyEntity = new Entity([], new FakeTranslator());
        $this->assertEquals(false, $EmptyEntity->knowsIfItIsNight());
        $this->assertEquals(false, $EmptyEntity->isNight());

        $IsNotNight = new Entity([
            Entity::IS_NIGHT => false,
        ], new FakeTranslator());
        $this->assertEquals(true, $IsNotNight->knowsIfItIsNight());
        $this->assertEquals(false, $IsNotNight->isNight());

        $IsNight = new Entity([
            Entity::IS_NIGHT => true,
        ], new FakeTranslator());
        $this->assertEquals(true, $IsNight->knowsIfItIsNight());
        $this->assertEquals(true, $IsNight->isNight());
    }

    #[DataProvider('provideNullableNumericGetters')]
    public function testNullableGetterReturnsNullWhenUnderlyingValueIsNull(string $method, string $key, string $nonNullValue, int|float $expected): void
    {
        $Entity = new Entity([
            $key => null,
        ], new FakeTranslator());

        $this->assertNull($Entity->{$method}());
    }

    #[DataProvider('provideNullableNumericGetters')]
    public function testNullableGetterCastsNonNullValueCorrectly(string $method, string $key, string $nonNullValue, int|float $expected): void
    {
        $Entity = new Entity([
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
        yield 'energy' => ['energy', Entity::ENERGY, '250', 250];
        yield 'energyInRest' => ['energyInRest', Entity::ENERGY_REST, '50', 50];
        yield 'hrAvg' => ['hrAvg', Entity::HR_AVG, '140', 140];
        yield 'hrMax' => ['hrMax', Entity::HR_MAX, '180', 180];
        yield 'hrAvgActive' => ['hrAvgActive', Entity::HR_AVG_ACTIVE, '145', 145];
        yield 'maxHrUser' => ['maxHrUser', Entity::MAX_HR_USER, '190', 190];
        yield 'fitRecoveryTime' => ['fitRecoveryTime', Entity::FIT_RECOVERY_TIME, '30', 30];
        yield 'fitHRVscore' => ['fitHRVscore', Entity::FIT_HRV_ANALYSIS, '5', 5];
        yield 'fitTrainingEffectBenefit' => ['fitTrainingEffectBenefit', Entity::FIT_TRAINING_EFFECT_BENEFIT, '3', 3];
        yield 'fitPerformanceCondition' => ['fitPerformanceCondition', Entity::FIT_PERFORMANCE_CONDITION, '2', 2];
        yield 'fitPerformanceConditionEnd' => ['fitPerformanceConditionEnd', Entity::FIT_PERFORMANCE_CONDITION_END, '4', 4];
        yield 'fitLactateThresholdHR' => ['fitLactateThresholdHR', Entity::FIT_LACTATE_THRESHOLD_HR, '165', 165];
        yield 'fitTotalAscent' => ['fitTotalAscent', Entity::FIT_TOTAL_ASCENT, '500', 500];
        yield 'fitTotalDescent' => ['fitTotalDescent', Entity::FIT_TOTAL_DESCENT, '480', 480];
        yield 'fitSelfEvaluationFeeling' => ['fitSelfEvaluationFeeling', Entity::FIT_SELF_ELEVATION_FEELING, '2', 2];
        yield 'fitSelfEvaluationPerceivedEffort' => ['fitSelfEvaluationPerceivedEffort', Entity::FIT_SELF_ELEVATION_PERCEIVED_EFFORT, '5', 5];
        yield 'fitLoadPeak' => ['fitLoadPeak', Entity::FIT_LOAD_PEAK, '100', 100];
        yield 'fitRunTime' => ['fitRunTime', Entity::FIT_RUN_TIME, '3000', 3000];
        yield 'fitWalkTime' => ['fitWalkTime', Entity::FIT_WALK_TIME, '200', 200];
        yield 'fitStandTime' => ['fitStandTime', Entity::FIT_STAND_TIME, '60', 60];
        yield 'fitSweatLoss' => ['fitSweatLoss', Entity::FIT_SWEAT_LOSS, '750', 750];
        yield 'avgRespirationRate' => ['avgRespirationRate', Entity::AVG_RESPIRATION_RATE, '18', 18];
        yield 'maxRespirationRate' => ['maxRespirationRate', Entity::MAX_RESPIRATION_RATE, '35', 35];
        yield 'rpe' => ['rpe', Entity::RPE, '7', 7];
        yield 'trimp' => ['trimp', Entity::TRIMP, '120', 120];
        yield 'cadence' => ['cadence', Entity::CADENCE, '180', 180];
        yield 'power' => ['power', Entity::POWER, '250', 250];
        yield 'strideLength' => ['strideLength', Entity::STRIDE_LENGTH, '120', 120];
        yield 'totalStrokes' => ['totalStrokes', Entity::TOTAL_STROKES, '40', 40];
        yield 'swolf' => ['swolf', Entity::SWOLF, '35', 35];
        yield 'totalCycles' => ['totalCycles', Entity::TOTAL_CYCLES, '20', 20];
        yield 'groundcontact' => ['groundcontact', Entity::GROUNDCONTACT, '250', 250];
        yield 'verticalOscillation' => ['verticalOscillation', Entity::VERTICAL_OSCILLATION, '90', 90];
        yield 'groundContactBalance' => ['groundContactBalance', Entity::GROUNDCONTACT_BALANCE, '5000', 5000];
        yield 'groundContactBalanceLeft' => ['groundContactBalanceLeft', Entity::GROUNDCONTACT_BALANCE, '5000', 5000];
        yield 'verticalRatio' => ['verticalRatio', Entity::VERTICAL_RATIO, '75', 75];
        yield 'footstrikeTypeLeft' => ['footstrikeTypeLeft', Entity::AVG_FOOTSTRIKE_TYPE_LEFT, '2', 2];
        yield 'footstrikeTypeRight' => ['footstrikeTypeRight', Entity::AVG_FOOTSTRIKE_TYPE_RIGHT, '3', 3];
        yield 'typeid' => ['typeid', Entity::TYPEID, '7', 7];
        // float-returning (13)
        yield 'vo2maxByHeartRate' => ['vo2maxByHeartRate', Entity::VO2MAX, '45.5', 45.5];
        yield 'vo2maxByTime' => ['vo2maxByTime', Entity::VO2MAX_BY_TIME, '46.2', 46.2];
        yield 'vo2maxWithElevation' => ['vo2maxWithElevation', Entity::VO2MAX_WITH_ELEVATION, '47.0', 47.0];
        yield 'fitVO2maxEstimate' => ['fitVO2maxEstimate', Entity::FIT_VO2MAX_ESTIMATE, '48.3', 48.3];
        yield 'fitTrainingEffect' => ['fitTrainingEffect', Entity::FIT_TRAINING_EFFECT, '3.5', 3.5];
        yield 'fitAnaerobicTrainingEffect' => ['fitAnaerobicTrainingEffect', Entity::FIT_ANAEROBIC_TRAINING_EFFECT, '2.1', 2.1];
        yield 'fitLactateThresholdPace' => ['fitLactateThresholdPace', Entity::FIT_LACTATE_THRESHOLD_PACE, '3.33', 3.33];
        yield 'impactGsLeft' => ['impactGsLeft', Entity::AVG_IMPACT_GS_LEFT, '1.2', 1.2];
        yield 'impactGsRight' => ['impactGsRight', Entity::AVG_IMPACT_GS_RIGHT, '1.3', 1.3];
        yield 'brakingGsLeft' => ['brakingGsLeft', Entity::AVG_BRAKING_GS_LEFT, '0.8', 0.8];
        yield 'brakingGsRight' => ['brakingGsRight', Entity::AVG_BRAKING_GS_RIGHT, '0.9', 0.9];
        yield 'pronationExcursionLeft' => ['pronationExcursionLeft', Entity::AVG_PRONATION_EXCURSION_LEFT, '5.5', 5.5];
        yield 'pronationExcursionRight' => ['pronationExcursionRight', Entity::AVG_PRONATION_EXCURSION_RIGHT, '6.1', 6.1];
    }

    public function testGroundContactBalanceRightReturnsNullWhenUnderlyingValueIsNull(): void
    {
        $Entity = new Entity([
            Entity::GROUNDCONTACT_BALANCE => null,
        ], new FakeTranslator());

        $this->assertNull($Entity->groundContactBalanceRight());
    }

    public function testGroundContactBalanceRightComputesComplementOfBalance(): void
    {
        $Entity = new Entity([
            Entity::GROUNDCONTACT_BALANCE => '5000',
        ], new FakeTranslator());

        $this->assertSame(5000, $Entity->groundContactBalanceRight());
    }

    #[DataProvider('storedPaceGoals')]
    public function testPaceGoalContainsOnlyCompleteSplits(?string $stored, int $expectedSplits): void
    {
        $Entity = new Entity([
            Entity::PACE_GOAL => $stored,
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
        $Entity = new Entity([
            Entity::SPLITS_ADDITIONAL => $stored,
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
        $Entity = new Entity([
            Entity::FIT_TRAINING_EFFECT => '9.9',
            Entity::FIT_ANAEROBIC_TRAINING_EFFECT => '5.1',
        ], new FakeTranslator());

        $this->assertNull($Entity->fitTrainingEffect());
        $this->assertNull($Entity->fitAnaerobicTrainingEffect());
    }

    public function testImpossibleHumidityAndWeatherSourceAreUnknown(): void
    {
        $weather = new Entity([
            Entity::HUMIDITY => 255,
            Entity::WEATHER_SOURCE => 255,
        ], new FakeTranslator())->weather();

        $this->assertTrue($weather->humidity()->isUnknown());
        $this->assertFalse($weather->sourceIsKnown());
    }

    public function testFitSweatLossReturnsCastValue(): void
    {
        $Entity = new Entity([
            Entity::FIT_SWEAT_LOSS => '750',
        ], new FakeTranslator());

        $this->assertSame(750, $Entity->fitSweatLoss());
    }

    public function testFitSweatLossReturnsNullWhenUnderlyingValueIsNull(): void
    {
        $Entity = new Entity([
            Entity::FIT_SWEAT_LOSS => null,
        ], new FakeTranslator());

        $this->assertNull($Entity->fitSweatLoss());
    }
}
