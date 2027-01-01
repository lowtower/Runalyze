<?php

declare(strict_types=1);

namespace App\Tests\Component\Tool\Anova;

use App\Component\Tool\Anova\QueryValue\BrakingGsLeft;
use App\Component\Tool\Anova\QueryValue\BrakingGsRight;
use App\Component\Tool\Anova\QueryValue\ClimbScore;
use App\Component\Tool\Anova\QueryValue\Duration;
use App\Component\Tool\Anova\QueryValue\FitHrvAnalysis;
use App\Component\Tool\Anova\QueryValue\FitLoadPeak;
use App\Component\Tool\Anova\QueryValue\FitPerformanceConditionEnd;
use App\Component\Tool\Anova\QueryValue\FitPerformanceConditionStart;
use App\Component\Tool\Anova\QueryValue\FitRecoveryTime;
use App\Component\Tool\Anova\QueryValue\FitTrainingEffect;
use App\Component\Tool\Anova\QueryValue\FitVo2maxEstimate;
use App\Component\Tool\Anova\QueryValue\FootstrikeTypeLeft;
use App\Component\Tool\Anova\QueryValue\FootstrikeTypeRight;
use App\Component\Tool\Anova\QueryValue\GroundContactBalance;
use App\Component\Tool\Anova\QueryValue\GroundContactTime;
use App\Component\Tool\Anova\QueryValue\HeartRateAverage;
use App\Component\Tool\Anova\QueryValue\HeartRateMaximum;
use App\Component\Tool\Anova\QueryValue\ImpactGsLeft;
use App\Component\Tool\Anova\QueryValue\ImpactGsRight;
use App\Component\Tool\Anova\QueryValue\PercentageHilly;
use App\Component\Tool\Anova\QueryValue\Power;
use App\Component\Tool\Anova\QueryValue\PronationExcursionLeft;
use App\Component\Tool\Anova\QueryValue\PronationExcursionRight;
use App\Component\Tool\Anova\QueryValue\Rpe;
use App\Component\Tool\Anova\QueryValue\Trimp;
use App\Component\Tool\Anova\QueryValue\VerticalOscillation;
use App\Component\Tool\Anova\QueryValue\Vo2max;
use App\Component\Tool\Anova\QueryValue\Vo2maxWithElevation;
use App\Component\Tool\Anova\QueryValue\WeatherHumidity;
use App\Component\Tool\Anova\QueryValue\WeatherPressure;
use App\Component\Tool\Anova\QueryValue\WeatherTemperature;
use App\Component\Tool\Anova\QueryValue\WeatherWindSpeed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QueryValueColumnNamesTest extends TestCase
{
    #[DataProvider('provideClassesAndExpectedColumns')]
    public function testGetColumnReturnsExpectedColumnName(string $className, string $expectedColumn): void
    {
        $instance = new $className();

        $reflection = new \ReflectionObject($instance);
        $method = $reflection->getMethod('getColumn');

        $this->assertSame($expectedColumn, $method->invoke($instance));
    }

    public static function provideClassesAndExpectedColumns(): \Iterator
    {
        yield 'FitVo2maxEstimate' => [FitVo2maxEstimate::class, 'fitVO2maxEstimate'];
        yield 'FootstrikeTypeLeft' => [FootstrikeTypeLeft::class, 'avgFootstrikeTypeLeft'];
        yield 'FootstrikeTypeRight' => [FootstrikeTypeRight::class, 'avgFootstrikeTypeRight'];
        yield 'GroundContactTime' => [GroundContactTime::class, 'groundcontact'];
        yield 'ImpactGsLeft' => [ImpactGsLeft::class, 'avgImpactGsLeft'];
        yield 'ImpactGsRight' => [ImpactGsRight::class, 'avgImpactGsRight'];
        yield 'PercentageHilly' => [PercentageHilly::class, 'percentageHilly'];
        yield 'Power' => [Power::class, 'power'];
        yield 'PronationExcursionLeft' => [PronationExcursionLeft::class, 'avgPronationExcursionLeft'];
        yield 'PronationExcursionRight' => [PronationExcursionRight::class, 'avgPronationExcursionRight'];
        yield 'Rpe' => [Rpe::class, 'rpe'];
        yield 'VerticalOscillation' => [VerticalOscillation::class, 'verticalOscillation'];
        yield 'WeatherWindSpeed' => [WeatherWindSpeed::class, 'windSpeed'];
        yield 'BrakingGsLeft' => [BrakingGsLeft::class, 'avgBrakingGsLeft'];
        yield 'BrakingGsRight' => [BrakingGsRight::class, 'avgBrakingGsRight'];
        yield 'FitRecoveryTime' => [FitRecoveryTime::class, 'fitRecoveryTime'];
        yield 'Trimp' => [Trimp::class, 'trimp'];
        yield 'WeatherPressure' => [WeatherPressure::class, 'pressure'];
        yield 'GroundContactBalance' => [GroundContactBalance::class, 'groundcontactBalance'];
        yield 'HeartRateMaximum' => [HeartRateMaximum::class, 'pulseMax'];
        yield 'ClimbScore' => [ClimbScore::class, 'climbScore'];
        yield 'FitHrvAnalysis' => [FitHrvAnalysis::class, 'fitHrvAnalysis'];
        yield 'FitLoadPeak' => [FitLoadPeak::class, 'fitLoadPeak'];
        yield 'FitTrainingEffect' => [FitTrainingEffect::class, 'fitTrainingEffect'];
        yield 'HeartRateAverage' => [HeartRateAverage::class, 'pulseAvg'];
        yield 'WeatherHumidity' => [WeatherHumidity::class, 'humidity'];
        yield 'WeatherTemperature' => [WeatherTemperature::class, 'temperature'];
        yield 'Duration' => [Duration::class, 's'];
        yield 'FitPerformanceConditionStart' => [FitPerformanceConditionStart::class, 'fitPerformanceCondition'];
        yield 'FitPerformanceConditionEnd' => [FitPerformanceConditionEnd::class, 'fitPerformanceConditionEnd'];
        yield 'Vo2max' => [Vo2max::class, 'vo2max'];
        // Vo2maxWithElevation is the ONLY thing it overrides from Vo2max
        //    its addSelectionToQuery()/getValueUnit() are inherited unchanged (see Vo2maxAndElevationTest).
        yield 'Vo2maxWithElevation' => [Vo2maxWithElevation::class, 'vo2maxWithElevation'];
    }
}
