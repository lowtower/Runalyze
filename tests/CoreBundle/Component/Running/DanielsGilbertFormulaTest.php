<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Running;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Running\DanielsGilbertFormula;

#[Group('default')]
final class DanielsGilbertFormulaTest extends TestCase
{
    /**
     * @param array<int, int> $results
     */
    #[DataProvider('raceResults')]
    public function testEstimateFromRaceResult(float $distance, array $results): void
    {
        foreach ($results as $vo2max => $seconds) {
            $this->assertEqualsWithDelta($vo2max, new DanielsGilbertFormula()->estimateFromRaceResult($distance, $seconds), 0.1);
        }
    }

    /**
     * @return iterable<string, array{float, array<int, int>}>
     */
    public static function raceResults(): iterable
    {
        yield '5k' => [5.0, [
            30 => 30 * 60 + 40,
            35 => 27 * 60,
            40 => 24 * 60 + 8,
            45 => 21 * 60 + 50,
            50 => 19 * 60 + 57,
            55 => 18 * 60 + 22,
            60 => 17 * 60 + 3,
            65 => 15 * 60 + 54,
            70 => 14 * 60 + 55,
            75 => 14 * 60 + 3,
            80 => 13 * 60 + 18,
            85 => 12 * 60 + 37,
        ]];
        yield '10k' => [10.0, [
            30 => 3600 + 3 * 60 + 46,
            35 => 56 * 60 + 3,
            40 => 50 * 60 + 3,
            45 => 45 * 60 + 16,
            50 => 41 * 60 + 21,
            55 => 38 * 60 + 6,
            60 => 35 * 60 + 22,
            65 => 33 * 60 + 1,
            70 => 31 * 60,
            75 => 29 * 60 + 14,
            80 => 27 * 60 + 41,
            85 => 26 * 60 + 19,
        ]];
        yield '21k' => [21.0975, [
            30 => 2 * 3600 + 21 * 60 + 4,
            35 => 2 * 3600 + 4 * 60 + 13,
            40 => 3600 + 50 * 60 + 59,
            45 => 3600 + 40 * 60 + 20,
            50 => 3600 + 31 * 60 + 35,
            55 => 3600 + 24 * 60 + 18,
            60 => 3600 + 18 * 60 + 9,
            65 => 3600 + 12 * 60 + 53,
            70 => 3600 + 8 * 60 + 21,
            75 => 3600 + 4 * 60 + 23,
            80 => 3600 + 0 * 60 + 54,
            85 => 57 * 60 + 50,
        ]];
        yield '42k' => [42.195, [
            30 => 4 * 3600 + 49 * 60 + 17,
            35 => 4 * 3600 + 16 * 60 + 3,
            40 => 3 * 3600 + 49 * 60 + 45,
            45 => 3 * 3600 + 28 * 60 + 26,
            50 => 3 * 3600 + 10 * 60 + 49,
            55 => 2 * 3600 + 56 * 60 + 1,
            60 => 2 * 3600 + 43 * 60 + 25,
            65 => 2 * 3600 + 32 * 60 + 35,
            70 => 2 * 3600 + 23 * 60 + 10,
            75 => 2 * 3600 + 14 * 60 + 55,
            80 => 2 * 3600 + 7 * 60 + 38,
            85 => 2 * 3600 + 60 + 10,
        ]];
    }

    #[DataProvider('unrealisticResults')]
    public function testUnrealisticResultsAreIgnored(?float $distance, float $seconds): void
    {
        $this->assertSame(0.0, new DanielsGilbertFormula()->estimateFromRaceResult($distance, $seconds));
    }

    /**
     * @return iterable<string, array{?float, float}>
     */
    public static function unrealisticResults(): iterable
    {
        yield 'no time' => [1.0, 0.0];
        yield 'no distance' => [null, 600.0];
        yield 'too slow' => [1.0, 3600.0];
        yield 'too fast' => [10.0, 300.0];
    }

    public function testEstimateFromHeartRate(): void
    {
        $formula = new DanielsGilbertFormula();

        $this->assertEqualsWithDelta($formula->estimateFromVelocity(250.0), $formula->estimateFromHeartRate(10.0, 2400.0, 1.0), 0.5);
        $this->assertEqualsWithDelta(57.27, $formula->estimateFromHeartRate(10.0, 2400.0, 0.9), 0.01);
    }

    #[DataProvider('incompleteActivities')]
    public function testEstimateFromHeartRateRequiresCompleteActivity(?float $distance, ?float $seconds, float $relativeHeartRate): void
    {
        $this->assertSame(0.0, new DanielsGilbertFormula()->estimateFromHeartRate($distance, $seconds, $relativeHeartRate));
    }

    /**
     * @return iterable<string, array{?float, ?float, float}>
     */
    public static function incompleteActivities(): iterable
    {
        yield 'no distance' => [null, 2400.0, 0.9];
        yield 'missing time' => [10.0, null, 0.9];
        yield 'time of zero' => [10.0, 0.0, 0.9];
        yield 'no heart rate' => [10.0, 2400.0, 0.0];
    }

    public function testVelocityOfFourMinutesPerKilometer(): void
    {
        $formula = new DanielsGilbertFormula();
        $vo2max = $formula->estimateFromVelocity(250.0);

        $this->assertEqualsWithDelta(48.0, $vo2max, 0.6);
        $this->assertEqualsWithDelta(250.0, $formula->velocityFor($vo2max), 0.1);
        $this->assertSame(240.0, $formula->paceFor($vo2max));
    }

    public function testVeryLowVelocityHasNoVO2max(): void
    {
        $this->assertSame(0.0, new DanielsGilbertFormula()->estimateFromVelocity(16.67));
    }

    public function testPaceDependsOnTheIntensity(): void
    {
        $formula = new DanielsGilbertFormula();

        $this->assertSame($formula->paceFor(40.0), $formula->paceFor(50.0, 0.8));
    }

    public function testMissingVO2maxHasNoVelocityAndPace(): void
    {
        $formula = new DanielsGilbertFormula();

        $this->assertSame(0.0, $formula->velocityFor(0.0));
        $this->assertSame(0.0, $formula->paceFor(0.0));
    }

    /**
     * @see J. Daniels, Running Formula, German edition, table 2.2, p. 42f.
     */
    public function testRelativeVelocityAtHeartRate(): void
    {
        $heartRates = [
            // % vVO2max => % of the maximal heart rate
            59 => 65,
            60 => 66,
            61 => 67,
            62 => 68,
            63 => 69,
            64 => 70,
            65 => 71,
            66 => 72,
            67 => 73,
            68 => 74,
            69 => 75,
            70 => 75.5,
            71 => 76,
            72 => 77,
            73 => 78,
            74 => 79,
            75 => 80,
            76 => 81,
            77 => 82,
            78 => 83,
            79 => 84,
            80 => 85,
            81 => 86,
            82 => 87,
            83 => 88,
            84 => 89,
            85 => 89.5,
            86 => 90,
            87 => 91,
            88 => 92,
            89 => 92.5,
            90 => 93,
            91 => 94,
            92 => 95,
            93 => 96,
            94 => 97,
            95 => 97.5,
            96 => 98,
            97 => 98.5,
            98 => 99,
            99 => 99.5,
            100 => 100,
        ];

        foreach ($heartRates as $velocity => $heartRate) {
            $this->assertEqualsWithDelta($velocity / 100, DanielsGilbertFormula::relativeVelocityAt($heartRate / 100), 0.0125);
        }
    }
}
