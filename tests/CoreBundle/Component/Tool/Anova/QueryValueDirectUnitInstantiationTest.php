<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Anova;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\BrakingGsLeft;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\BrakingGsRight;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\ClimbScore;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\Duration;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\FitHrvAnalysis;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\FitPerformanceConditionEnd;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\FitPerformanceConditionStart;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\FitRecoveryTime;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\FitTrainingEffect;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\FitVo2maxEstimate;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\FlightRatio;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\FlightTime;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\FootstrikeTypeLeft;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\FootstrikeTypeRight;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\GroundContactBalance;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\GroundContactTime;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\ImpactGsLeft;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\ImpactGsRight;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\PercentageHilly;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\Power;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\PronationExcursionLeft;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\PronationExcursionRight;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\QueryValueInterface;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\Rpe;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\Trimp;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\VerticalOscillation;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\WeatherHumidity;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue\WeatherPressure;
use Runalyze\Bundle\CoreBundle\Component\Unit\LinearUnit;

final class QueryValueDirectUnitInstantiationTest extends TestCase
{
    /**
     * @param class-string<QueryValueInterface> $className
     */
    #[DataProvider('provideClassesAndExpectedUnits')]
    public function testGetValueUnitReturnsExpectedUnit(string $className, LinearUnit $expectedUnit): void
    {
        $instance = new $className();
        $unitSystem = $this->createStub(UnitSystem::class);

        $unit = $instance->getValueUnit($unitSystem);

        $this->assertEquals($expectedUnit, $unit);
    }

    /**
     * @return \Iterator<string, array{class-string<QueryValueInterface>, LinearUnit}>
     */
    public static function provideClassesAndExpectedUnits(): \Iterator
    {
        yield 'FitVo2maxEstimate' => [FitVo2maxEstimate::class, new LinearUnit()];
        yield 'FootstrikeTypeLeft' => [FootstrikeTypeLeft::class, new LinearUnit()];
        yield 'FootstrikeTypeRight' => [FootstrikeTypeRight::class, new LinearUnit()];
        yield 'GroundContactTime' => [GroundContactTime::class, new LinearUnit('ms')];
        yield 'ImpactGsLeft' => [ImpactGsLeft::class, new LinearUnit('G')];
        yield 'ImpactGsRight' => [ImpactGsRight::class, new LinearUnit('G')];
        yield 'PercentageHilly' => [PercentageHilly::class, new LinearUnit('%', 100, 0)];
        yield 'Power' => [Power::class, new LinearUnit('W')];
        yield 'PronationExcursionLeft' => [PronationExcursionLeft::class, new LinearUnit('°')];
        yield 'PronationExcursionRight' => [PronationExcursionRight::class, new LinearUnit('°')];
        yield 'Rpe' => [Rpe::class, new LinearUnit()];
        yield 'VerticalOscillation' => [VerticalOscillation::class, new LinearUnit('cm', 0.1, 1)];
        yield 'BrakingGsLeft' => [BrakingGsLeft::class, new LinearUnit('G')];
        yield 'BrakingGsRight' => [BrakingGsRight::class, new LinearUnit('G')];
        yield 'FitRecoveryTime' => [FitRecoveryTime::class, new LinearUnit('h', 1 / 60, 0)];
        yield 'Trimp' => [Trimp::class, new LinearUnit()];
        yield 'WeatherPressure' => [WeatherPressure::class, new LinearUnit('hpa')];
        yield 'GroundContactBalance' => [GroundContactBalance::class, new LinearUnit('%L', 0.01, 2)];
        yield 'ClimbScore' => [ClimbScore::class, new LinearUnit()];
        yield 'FitHrvAnalysis' => [FitHrvAnalysis::class, new LinearUnit()];
        yield 'FitTrainingEffect' => [FitTrainingEffect::class, new LinearUnit()];
        yield 'WeatherHumidity' => [WeatherHumidity::class, new LinearUnit('%')];
        yield 'Duration' => [Duration::class, new LinearUnit('h', 1 / 3600, 1)];
        yield 'FitPerformanceConditionStart' => [FitPerformanceConditionStart::class, new LinearUnit('', 1.0, 0, -100.0)];
        yield 'FitPerformanceConditionEnd' => [FitPerformanceConditionEnd::class, new LinearUnit('', 1.0, 0, -100.0)];
        yield 'FlightTime' => [FlightTime::class, new LinearUnit('ms')];
        yield 'FlightRatio' => [FlightRatio::class, new LinearUnit('%', 100, 1)];
    }
}
