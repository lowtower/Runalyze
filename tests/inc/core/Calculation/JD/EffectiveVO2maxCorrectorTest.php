<?php

declare(strict_types=1);

namespace Runalyze\Tests\Calculation\JD;

use Runalyze\Model\Activity;
use Runalyze\Sports\Running\VO2max\EffectiveVO2maxCorrector;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class EffectiveVO2maxCorrectorTest extends \PHPUnit\Framework\TestCase
{
    public function testConstructorUsesNeutralDefaultFactor(): void
    {
        $this->assertEqualsWithDelta(1.0, new EffectiveVO2maxCorrector()->factor(), PHP_FLOAT_EPSILON);
    }

    public function testExplicitFactorsAreIndependent(): void
    {
        $first = new EffectiveVO2maxCorrector(1.25);
        $second = new EffectiveVO2maxCorrector(1.5);

        $this->assertEqualsWithDelta(1.25, $first->factor(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.5, $second->factor(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.0, new EffectiveVO2maxCorrector()->factor(), PHP_FLOAT_EPSILON);
    }

    public function testExplicitZeroRemainsZero(): void
    {
        $this->assertEqualsWithDelta(0.0, new EffectiveVO2maxCorrector(0.0)->factor(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.0, new EffectiveVO2maxCorrector()->factor(), PHP_FLOAT_EPSILON);
    }

    public function testFactorIsCalculatedFromActivity(): void
    {
        $activity = new Activity\Entity([
            Activity\Entity::VO2MAX => 50.0,
            Activity\Entity::VO2MAX_BY_TIME => 60.0,
        ], new FakeTranslator());

        $corrector = new EffectiveVO2maxCorrector();

        $this->assertEqualsWithDelta(
            1.2,
            $corrector->fromActivity($activity),
            0.0001
        );

        $this->assertEqualsWithDelta(
            1.2,
            $corrector->factor(),
            0.0001
        );
    }

    public function testFactorFromActivityFallsBackToOneWithoutHeartRateVo2max(): void
    {
        $activity = new Activity\Entity([
            Activity\Entity::VO2MAX => 0.0,
            Activity\Entity::VO2MAX_BY_TIME => 60.0,
        ], new FakeTranslator());

        $corrector = new EffectiveVO2maxCorrector(1.5);

        $this->assertEqualsWithDelta(1.0, $corrector->fromActivity($activity), PHP_FLOAT_EPSILON);

        $this->assertEqualsWithDelta(1.0, $corrector->factor(), PHP_FLOAT_EPSILON);
    }
}
