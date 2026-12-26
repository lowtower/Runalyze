<?php

declare(strict_types=1);

namespace Runalyze\Tests\Sports\Running\VO2max;

use Runalyze\Sports\Running\VO2max\EffectiveVO2maxCorrector;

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
}
