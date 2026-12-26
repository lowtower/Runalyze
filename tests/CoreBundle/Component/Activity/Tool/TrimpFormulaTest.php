<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Tool;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Account\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Account\Gender;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TrimpFormula;

#[Group('default')]
final class TrimpFormulaTest extends TestCase
{
    private const array DURATIONS = [
        120 => 30,
        125 => 60,
        130 => 120,
        135 => 120,
        140 => 300,
        145 => 300,
        150 => 240,
        155 => 30,
        160 => 30,
        165 => 120,
        170 => 30,
    ];

    /**
     * @see http://fellrnr.com/wiki/TRIMP#Worked_Example
     */
    #[DataProvider('referenceAthletes')]
    public function testReferenceExample(Athlete $athlete, int $heartRate): void
    {
        $this->assertEqualsWithDelta(32.0, new TrimpFormula($athlete)->valueFor([
            $heartRate => 30 * 60,
        ]), 0.32);
    }

    /**
     * @return iterable<string, array{Athlete, int}>
     */
    public static function referenceAthletes(): iterable
    {
        yield 'with resting heart rate' => [new Athlete(Gender::Male, 200, 40), 130];
        yield 'without resting heart rate' => [new Athlete(Gender::Male, 160, 0), 90];
    }

    #[DataProvider('genders')]
    public function testMaximalEffortHasTheSameValueForEveryGender(Gender $gender): void
    {
        $maximalEffort = [
            200 => 60,
        ];
        $expected = new TrimpFormula(new Athlete(Gender::Male, 200, 60))->valueFor($maximalEffort);

        $this->assertEqualsWithDelta($expected, new TrimpFormula(new Athlete($gender, 200, 60))->valueFor($maximalEffort), 0.01 * $expected);
    }

    /**
     * @return iterable<string, array{Gender}>
     */
    public static function genders(): iterable
    {
        yield 'female' => [Gender::Female];
        yield 'not set' => [Gender::None];
    }

    #[DataProvider('athletesWithDefaults')]
    public function testDefaultHeartRates(Athlete $athlete): void
    {
        $this->assertSame(
            new TrimpFormula(new Athlete(Gender::None, 200, 60))->valueFor(self::DURATIONS),
            new TrimpFormula($athlete)
                ->valueFor(self::DURATIONS)
        );
    }

    /**
     * @return iterable<string, array{Athlete}>
     */
    public static function athletesWithDefaults(): iterable
    {
        yield 'unknown heart rates' => [new Athlete()];
        yield 'maximum equals resting heart rate' => [new Athlete(Gender::None, 70, 70)];
        yield 'maximum below resting heart rate' => [new Athlete(Gender::None, 50, 70)];
    }

    public function testSameProportionOfTheHeartRateReserveHasTheSameValue(): void
    {
        $this->assertEqualsWithDelta(
            new TrimpFormula(new Athlete(Gender::None, 200, 60))->valueFor([
                130 => 600,
            ]),
            new TrimpFormula(new Athlete(Gender::None, 180, 40))->valueFor([
                110 => 600,
            ]),
            PHP_FLOAT_EPSILON
        );
    }

    public function testHeartRateBelowTheRestingHeartRateHasNoValue(): void
    {
        $this->assertEqualsWithDelta(0.0, new TrimpFormula(new Athlete())->valueFor([
            1 => 3600,
        ]), PHP_FLOAT_EPSILON);
    }

    public function testIntervalsHaveALargerValueThanTheirAverage(): void
    {
        $formula = new TrimpFormula(new Athlete());

        $this->assertGreaterThan(
            1.02 * $formula->valueFor([
                130 => 60 * 60,
            ]),
            $formula->valueFor([
                120 => 50 * 60,
                180 => 10 * 60,
            ])
        );
    }

    public function testTimeSeriesIsWeightedByDuration(): void
    {
        $formula = new TrimpFormula(new Athlete());

        $this->assertSame($formula->valueFor([
            140 => 80,
            145 => 90,
            150 => 40,
        ]), $formula->valueForTimeSeries([140, 145, 140, 150], [60, 150, 170, 210]));
    }

    public function testEveryPointCountsOneSecondWithoutTimes(): void
    {
        $formula = new TrimpFormula(new Athlete());

        $this->assertSame($formula->valueFor([
            140 => 2,
            150 => 1,
        ]), $formula->valueForTimeSeries([140, 150, 140], []));
    }

    public function testSeriesOfDifferentSizesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Heart rate and duration array must be of equal size.');

        new TrimpFormula(new Athlete())->valueForTimeSeries([140, 150], [60]);
    }
}
