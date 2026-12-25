<?php

declare(strict_types=1);

namespace Runalyze\Calculation\Activity;

use Runalyze\Model\Trackdata;

final class VerticalRatioCalculatorTest extends \PHPUnit\Framework\TestCase
{
    public function testSingleValue(): void
    {
        $Calculator = new VerticalRatioCalculator(
            new Trackdata\Entity([
                Trackdata\Entity::VERTICAL_OSCILLATION => [100],
                Trackdata\Entity::STRIDE_LENGTH => [100],
            ])
        );
        $this->assertEquals([100], $Calculator->calculate());
    }

    public function testSimpleArray(): void
    {
        $Calculator = new VerticalRatioCalculator(
            new Trackdata\Entity([
                Trackdata\Entity::VERTICAL_OSCILLATION => [73, 80, 90, 100, 120],
                Trackdata\Entity::STRIDE_LENGTH => [100, 120, 150, 150, 150],
            ])
        );
        $this->assertEquals(
            [73, 67, 60, 67, 80],
            $Calculator->calculate()
        );
    }

    public function testCalculateReturnsEmptyArrayForIncompleteTrackdata(): void
    {
        $calculator = new VerticalRatioCalculator(
            new Trackdata\Entity([
                Trackdata\Entity::STRIDE_LENGTH => [100],
            ])
        );

        $this->assertSame([], $calculator->calculate());
    }

    public function testVerticalRatioIsNullForNonNumericOscillation(): void
    {
        $calculator = new VerticalRatioCalculator(
            new Trackdata\Entity([
                Trackdata\Entity::VERTICAL_OSCILLATION => ['foo'],
                Trackdata\Entity::STRIDE_LENGTH => [100],
            ])
        );

        $this->assertEquals(
            [null],
            $calculator->calculate()
        );
    }

    public function testGapsInOscillationArePreserved(): void
    {
        $calculator = new VerticalRatioCalculator(
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [10, 20, 30],
                Trackdata\Entity::VERTICAL_OSCILLATION => [50, null, 100],
                Trackdata\Entity::STRIDE_LENGTH => [100, 100, 100],
            ])
        );

        $this->assertEquals([50, null, 100], $calculator->calculate());
    }
}
