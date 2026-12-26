<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Tool;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TimeSeriesStatistics;

#[Group('default')]
final class TimeSeriesStatisticsTest extends TestCase
{
    public function testTimeIsRequired(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Provided trackdata object must have time array.');

        new TimeSeriesStatistics(new TrackSeries());
    }

    #[DataProvider('series')]
    public function testEverySeriesHasItsOwnStatistics(string $key, string $method, float $expectedMean = 20.0): void
    {
        $statistics = new TimeSeriesStatistics(new TrackSeries([
            TrackSeries::TIME => [10, 20, 30],
            $key => [10, 20, 30],
        ]));

        $this->assertTrue($statistics->{'has' . $method}());
        $this->assertSame($expectedMean, $statistics->{'get' . $method}()->mean());
        $this->assertSame([$method], array_values(array_filter(
            array_column(iterator_to_array(self::series()), 1),
            static fn (string $other): bool => $statistics->{'has' . $other}()
        )));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: float}>
     */
    public static function series(): iterable
    {
        yield 'Pace' => [TrackSeries::PACE, 'StatisticsForPace'];
        yield 'HeartRate' => [TrackSeries::HEARTRATE, 'StatisticsForHeartRate'];
        yield 'Cadence' => [TrackSeries::CADENCE, 'StatisticsForCadence'];
        yield 'StrideLength' => [TrackSeries::STRIDE_LENGTH, 'StatisticsForStrideLength'];
        yield 'Power' => [TrackSeries::POWER, 'StatisticsForPower'];
        yield 'Groundcontact' => [TrackSeries::GROUNDCONTACT, 'StatisticsForGroundcontact'];
        yield 'GroundcontactBalance' => [TrackSeries::GROUNDCONTACT_BALANCE, 'StatisticsForGroundcontactBalance'];
        yield 'VerticalOscillation' => [TrackSeries::VERTICAL_OSCILLATION, 'StatisticsForVerticalOscillation'];
        yield 'VerticalRatio' => [TrackSeries::VERTICAL_RATIO, 'StatisticsForVerticalRatio'];
        yield 'SaturatedHemoglobin' => [TrackSeries::SMO2_0, 'StatisticsForSaturatedHemoglobin'];
        yield 'SaturatedHemoglobin2' => [TrackSeries::SMO2_1, 'StatisticsForSaturatedHemoglobin2'];
        yield 'TotalHemoglobin' => [TrackSeries::THB_0, 'StatisticsForTotalHemoglobin'];
        yield 'TotalHemoglobin2' => [TrackSeries::THB_1, 'StatisticsForTotalHemoglobin2'];
        yield 'ImpactGsLeft' => [TrackSeries::IMPACT_GS_LEFT, 'StatisticsForImpactGsLeft', 200.0];
        yield 'ImpactGsRight' => [TrackSeries::IMPACT_GS_RIGHT, 'StatisticsForImpactGsRight', 200.0];
        yield 'BrakingGsLeft' => [TrackSeries::BRAKING_GS_LEFT, 'StatisticsForBrakingGsLeft', 200.0];
        yield 'BrakingGsRight' => [TrackSeries::BRAKING_GS_RIGHT, 'StatisticsForBrakingGsRight', 200.0];
        yield 'FootstrikeTypeLeft' => [TrackSeries::FOOTSTRIKE_TYPE_LEFT, 'StatisticsForFootstrikeTypeLeft'];
        yield 'FootstrikeTypeRight' => [TrackSeries::FOOTSTRIKE_TYPE_RIGHT, 'StatisticsForFootstrikeTypeRight'];
        yield 'PronationExcursionLeft' => [TrackSeries::PRONATION_EXCURSION_LEFT, 'StatisticsForPronationExcursionLeft', 200.0];
        yield 'PronationExcursionRight' => [TrackSeries::PRONATION_EXCURSION_RIGHT, 'StatisticsForPronationExcursionRight', 200.0];
    }

    public function testSeriesWithoutUsableValuesHaveNoStatistics(): void
    {
        $statistics = new TimeSeriesStatistics(new TrackSeries([
            TrackSeries::TIME => [10, 20, 30],
            TrackSeries::HEARTRATE => [120, 0, 140],
            TrackSeries::CADENCE => [null, null, null],
            TrackSeries::POWER => [0, 0, 0],
        ]));

        $this->assertSame(120.0, $statistics->getStatisticsForHeartRate()->min());
        $this->assertFalse($statistics->hasStatisticsForCadence());
        $this->assertFalse($statistics->hasStatisticsForPower());
    }

    public function testStatisticsOfAMissingSeriesAreRejected(): void
    {
        $statistics = new TimeSeriesStatistics(new TrackSeries([
            TrackSeries::TIME => [10, 20, 30],
        ]));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('No statistics available for "heartrate".');

        $statistics->getStatisticsForHeartRate();
    }
}
