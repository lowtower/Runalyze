<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Model\Prognosis;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\VO2max;

#[Group('default')]
final class VO2maxTest extends TestCase
{
    #[DataProvider('unreasonableValues')]
    public function testUnreasonableVO2maxHasNoPrognosis(float $vo2max): void
    {
        $prognosis = new VO2max($vo2max);

        $this->assertFalse($prognosis->areValuesValid());
        $this->assertNull($prognosis->getSeconds(10.0));
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function unreasonableValues(): iterable
    {
        yield 'missing' => [0.0];
        yield 'too low' => [14.9];
        yield 'too high' => [90.1];
    }

    public function testPrognosisWithoutAdjustment(): void
    {
        $distances = [5.0, 10.0, 21.0975, 42.195];
        $requirements = [
            30 => [[0, 30, 40], [1, 3, 46], [2, 21, 4], [4, 49, 17]],
            35 => [[0, 27, 0], [0, 56, 3], [2, 4, 13], [4, 16, 13]],
            40 => [[0, 24, 8], [0, 50, 3], [1, 50, 59], [3, 49, 45]],
            45 => [[0, 21, 50], [0, 45, 16], [1, 40, 20], [3, 28, 26]],
            50 => [[0, 19, 57], [0, 41, 21], [1, 31, 35], [3, 10, 49]],
            55 => [[0, 18, 22], [0, 38, 6], [1, 24, 18], [2, 56, 1]],
            60 => [[0, 17, 3], [0, 35, 22], [1, 18, 9], [2, 43, 25]],
            65 => [[0, 15, 54], [0, 33, 1], [1, 12, 53], [2, 32, 35]],
            70 => [[0, 14, 55], [0, 31, 0], [1, 8, 21], [2, 23, 10]],
            75 => [[0, 14, 3], [0, 29, 14], [1, 4, 23], [2, 14, 55]],
        ];

        foreach ($requirements as $effectiveVO2max => $times) {
            $prognosis = new VO2max($effectiveVO2max);

            $this->assertTrue($prognosis->areValuesValid());

            foreach ($times as $i => [$hours, $minutes, $seconds]) {
                $this->assertEqualsWithDelta(
                    $hours * 3600 + $minutes * 60 + $seconds,
                    $prognosis->getSeconds($distances[$i]),
                    $distances[$i] * 1.5
                );
            }
        }
    }

    public function testMissingMarathonShapeSlowsDownLongDistances(): void
    {
        $this->assertGreaterThan(new VO2max(50.0)->getSeconds(42.195), new VO2max(50.0, 0.0)->getSeconds(42.195));
        $this->assertSame(new VO2max(50.0)->getSeconds(42.195), new VO2max(50.0, 100.0)->getSeconds(42.195));
    }

    public function testVO2maxIsNotAdjustedWithoutMarathonShape(): void
    {
        $this->assertSame(30.0, new VO2max(30.0)->getAdjustedVO2max(0.0));
        $this->assertSame(30.0, new VO2max(30.0)->getAdjustedVO2max(50.0));
    }

    #[DataProvider('adjustmentFactors')]
    public function testAdjustedVO2max(float $marathonShape, float $distance, float $expectedFactor): void
    {
        $this->assertEqualsWithDelta(30.0 * $expectedFactor, new VO2max(30.0, $marathonShape)->getAdjustedVO2max($distance), 0.3);
        $this->assertEqualsWithDelta(60.0 * $expectedFactor, new VO2max(60.0, $marathonShape)->getAdjustedVO2max($distance), 0.6);
    }

    /**
     * @return iterable<string, array{float, float, float}>
     */
    public static function adjustmentFactors(): iterable
    {
        yield '0 % shape for 0 km' => [0.0, 0.0, 1.00];
        yield '0 % shape for 10 km' => [0.0, 10.0, 0.93];
        yield '0 % shape for 20 km' => [0.0, 20.0, 0.84];
        yield '0 % shape for 40 km' => [0.0, 40.0, 0.625];
        yield '0 % shape for 50 km' => [0.0, 50.0, 0.60];
        yield '0 % shape for 100 km' => [0.0, 100.0, 0.60];
        yield '50 % shape for 0 km' => [50.0, 0.0, 1.00];
        yield '50 % shape for 10 km' => [50.0, 10.0, 1.00];
        yield '50 % shape for 20 km' => [50.0, 20.0, 1.00];
        yield '50 % shape for 40 km' => [50.0, 40.0, 0.825];
        yield '50 % shape for 50 km' => [50.0, 50.0, 0.71];
        yield '50 % shape for 100 km' => [50.0, 100.0, 0.60];
        yield '100 % shape for 40 km' => [100.0, 40.0, 1.00];
        yield '100 % shape for 50 km' => [100.0, 50.0, 0.91];
        yield '100 % shape for 100 km' => [100.0, 100.0, 0.60];
        yield '200 % shape for 50 km' => [200.0, 50.0, 1.00];
        yield '200 % shape for 100 km' => [200.0, 100.0, 0.65];
        yield '300 % shape for 100 km' => [300.0, 100.0, 1.00];
    }
}
