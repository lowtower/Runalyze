<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Tool;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TimeSeriesStatistics;
use Runalyze\Model\Trackdata\Entity as TrackdataEntity;

#[Group('default')]
final class TimeSeriesStatisticsTest extends TestCase
{
    public function testTimeIsRequired(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Provided trackdata object must have time array.');

        new TimeSeriesStatistics(new TrackdataEntity());
    }

    #[DataProvider('series')]
    public function testEverySeriesHasItsOwnStatistics(string $key, string $method, float $expectedMean = 20.0): void
    {
        $statistics = new TimeSeriesStatistics(new TrackdataEntity([
            TrackdataEntity::TIME => [10, 20, 30],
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
        yield 'Pace' => [TrackdataEntity::PACE, 'StatisticsForPace'];
        yield 'HeartRate' => [TrackdataEntity::HEARTRATE, 'StatisticsForHeartRate'];
        yield 'Cadence' => [TrackdataEntity::CADENCE, 'StatisticsForCadence'];
        yield 'StrideLength' => [TrackdataEntity::STRIDE_LENGTH, 'StatisticsForStrideLength'];
        yield 'Power' => [TrackdataEntity::POWER, 'StatisticsForPower'];
        yield 'Groundcontact' => [TrackdataEntity::GROUNDCONTACT, 'StatisticsForGroundcontact'];
        yield 'GroundcontactBalance' => [TrackdataEntity::GROUNDCONTACT_BALANCE, 'StatisticsForGroundcontactBalance'];
        yield 'VerticalOscillation' => [TrackdataEntity::VERTICAL_OSCILLATION, 'StatisticsForVerticalOscillation'];
        yield 'VerticalRatio' => [TrackdataEntity::VERTICAL_RATIO, 'StatisticsForVerticalRatio'];
        yield 'SaturatedHemoglobin' => [TrackdataEntity::SMO2_0, 'StatisticsForSaturatedHemoglobin'];
        yield 'SaturatedHemoglobin2' => [TrackdataEntity::SMO2_1, 'StatisticsForSaturatedHemoglobin2'];
        yield 'TotalHemoglobin' => [TrackdataEntity::THB_0, 'StatisticsForTotalHemoglobin'];
        yield 'TotalHemoglobin2' => [TrackdataEntity::THB_1, 'StatisticsForTotalHemoglobin2'];
        yield 'ImpactGsLeft' => [TrackdataEntity::IMPACT_GS_LEFT, 'StatisticsForImpactGsLeft', 200.0];
        yield 'ImpactGsRight' => [TrackdataEntity::IMPACT_GS_RIGHT, 'StatisticsForImpactGsRight', 200.0];
        yield 'BrakingGsLeft' => [TrackdataEntity::BRAKING_GS_LEFT, 'StatisticsForBrakingGsLeft', 200.0];
        yield 'BrakingGsRight' => [TrackdataEntity::BRAKING_GS_RIGHT, 'StatisticsForBrakingGsRight', 200.0];
        yield 'FootstrikeTypeLeft' => [TrackdataEntity::FOOTSTRIKE_TYPE_LEFT, 'StatisticsForFootstrikeTypeLeft'];
        yield 'FootstrikeTypeRight' => [TrackdataEntity::FOOTSTRIKE_TYPE_RIGHT, 'StatisticsForFootstrikeTypeRight'];
        yield 'PronationExcursionLeft' => [TrackdataEntity::PRONATION_EXCURSION_LEFT, 'StatisticsForPronationExcursionLeft', 200.0];
        yield 'PronationExcursionRight' => [TrackdataEntity::PRONATION_EXCURSION_RIGHT, 'StatisticsForPronationExcursionRight', 200.0];
    }

    public function testSeriesWithoutUsableValuesHaveNoStatistics(): void
    {
        $statistics = new TimeSeriesStatistics(new TrackdataEntity([
            TrackdataEntity::TIME => [10, 20, 30],
            TrackdataEntity::HEARTRATE => [120, 0, 140],
            TrackdataEntity::CADENCE => [null, null, null],
            TrackdataEntity::POWER => [0, 0, 0],
        ]));

        $this->assertSame(120.0, $statistics->getStatisticsForHeartRate()->min());
        $this->assertFalse($statistics->hasStatisticsForCadence());
        $this->assertFalse($statistics->hasStatisticsForPower());
    }

    public function testStatisticsOfAMissingSeriesAreRejected(): void
    {
        $statistics = new TimeSeriesStatistics(new TrackdataEntity([
            TrackdataEntity::TIME => [10, 20, 30],
        ]));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('No statistics available for "heartrate".');

        $statistics->getStatisticsForHeartRate();
    }
}
