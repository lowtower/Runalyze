<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Bridge\Activity\Calculation;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\GradeAdjustedTimeCalculator;

#[Group('default')]
final class GradeAdjustedTimeCalculatorTest extends TestCase
{
    private const array TIMES = [0, 60, 120, 180];

    public function testTimeIsUnchangedOnAFlatCourse(): void
    {
        $this->assertEqualsWithDelta(180.0, new GradeAdjustedTimeCalculator()->calculate(self::TIMES, [0, 0, 0, 0]), 0.0001);
    }

    public function testTimeIsLowerForAnUphillCourse(): void
    {
        $this->assertLessThan(180.0, new GradeAdjustedTimeCalculator()->calculate(self::TIMES, [10, 10, 10, 10]));
    }

    public function testTimeIsHigherForADownhillCourse(): void
    {
        $this->assertGreaterThan(180.0, new GradeAdjustedTimeCalculator()->calculate(self::TIMES, [-10, -10, -10, -10]));
    }

    public function testEverySectionUsesTheGradientOfItsEnd(): void
    {
        $calculator = new GradeAdjustedTimeCalculator();

        $this->assertEqualsWithDelta(
            60.0 + $calculator->calculate([0, 60], [0, 10]),
            $calculator->calculate([0, 60, 60, 120], [10, 0, 5, 10]),
            0.0001
        );
    }

    public function testSinglePointHasNoDuration(): void
    {
        $this->assertEqualsWithDelta(0.0, new GradeAdjustedTimeCalculator()->calculate([10], [10]), PHP_FLOAT_EPSILON);
    }
}
