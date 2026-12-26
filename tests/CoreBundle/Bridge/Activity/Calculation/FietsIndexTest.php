<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Bridge\Activity\Calculation;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\FietsIndex;

#[Group('default')]
final class FietsIndexTest extends TestCase
{
    private FietsIndex $Fiets;

    protected function setUp(): void
    {
        $this->Fiets = new FietsIndex();
    }

    public function testSimpleValues(): void
    {
        $testMatrix = [
            [1.0, 10, 0.01],
            [1.0, 50, 0.25],
            [1.0, 100, 1.00],
            [2.0, 50, 0.125],
            [2.0, 100, 0.50],
            [2.0, 150, 1.125],
            [3.0, 150, 0.75],
            [3.0, 200, 1.333],
            [3.0, 300, 3.00],
            [5.0, 100, 0.20],
            [5.0, 200, 0.80],
            [5.0, 250, 1.25],
            [10.0, 300, 0.90],
            [10.0, 500, 2.50],
            [10.0, 750, 5.625],
            [15.0, 1000, 6.666],
        ];

        foreach ($testMatrix as $testValues) {
            $this->assertEqualsWithDelta(
                $testValues[2],
                $this->Fiets->getScoreFor($testValues[0], $testValues[1]),
                0.005,
                sprintf('Score for %.2f km with %u m fails.', $testValues[0], $testValues[1])
            );
        }
    }

    public function testThatAltitudeAtTopIsRespected(): void
    {
        $this->assertSame(
            $this->Fiets->getScoreFor(7.0, 350) + 0.0,
            $this->Fiets->getScoreFor(7.0, 350, 200)
        );

        $this->assertSame(
            $this->Fiets->getScoreFor(7.0, 350) + 0.0,
            $this->Fiets->getScoreFor(7.0, 350, 1000)
        );

        $this->assertLessThanOrEqual(
            $this->Fiets->getScoreFor(7.0, 350) + 1.0,
            $this->Fiets->getScoreFor(7.0, 350, 2000)
        );

        $this->assertLessThanOrEqual(
            $this->Fiets->getScoreFor(7.0, 350) + 1.743,
            $this->Fiets->getScoreFor(7.0, 350, 2743)
        );
    }

    public function testThatAltitudeAtTopCantDominateScore(): void
    {
        $this->assertEqualsWithDelta(1.5, $this->Fiets->getScoreFor(1.0, 100, 5000), PHP_FLOAT_EPSILON);
    }

    public function testManuaKea(): void
    {
        $this->assertEqualsWithDelta(28.48, $this->Fiets->getScoreFor(69.2, 4182, 4213), 0.01);
    }

    public function testAdditiveCalculationForExactProfile(): void
    {
        $this->assertSame(
            $this->Fiets->getScoreFor(10.0, 500),
            $this->Fiets->getScoreForProfile([[5.0, 0.05], [5.0, 0.05]])
        );

        $this->assertEqualsWithDelta(2.5, $this->Fiets->getScoreForProfile([[5.0, 0.05], [5.0, 0.05]]), 0.01);
        $this->assertEqualsWithDelta(3.33, $this->Fiets->getScoreForProfile([[2.5, 0.10], [7.5, 0.0333]]), 0.01);
        $this->assertEqualsWithDelta(4.33, $this->Fiets->getScoreForProfile([[2.5, 0.10], [7.5, 0.0333]], 2000), 0.01);
    }

    public function testDescentsDoNotCount(): void
    {
        $this->assertEqualsWithDelta(0.0, $this->Fiets->getScoreFor(1.0, -50), PHP_FLOAT_EPSILON);
    }

    public function testGradientsInProfilesAreLimited(): void
    {
        $this->assertEqualsWithDelta(
            $this->Fiets->getScoreForProfile([[1.0, 0.25]]),
            $this->Fiets->getScoreForProfile([[1.0, 0.50]]),
            PHP_FLOAT_EPSILON
        );
    }
}
