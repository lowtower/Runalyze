<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Data;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\HrvSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\StoredSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\StrokeType;

#[Group('default')]
final class StoredSeriesTest extends TestCase
{
    /**
     * @param list<int|float|null>|null $expected
     */
    #[DataProvider('numericSeries')]
    public function testOnlyNumericValuesAreKept(mixed $stored, ?array $expected): void
    {
        $this->assertSame([
            'series' => $expected,
        ], StoredSeries::withNumericValues([
            'series' => $stored,
        ], ['series']));
    }

    /**
     * @return iterable<string, array{mixed, list<int|float|null>|null}>
     */
    public static function numericSeries(): iterable
    {
        yield 'integers and decimals' => ['1|2.5|-3', [1, 2.5, -3]];
        yield 'array' => [['1', 2, null], [1, 2, null]];
        yield 'gaps and text' => ['1||x|4', [1, null, null, 4]];
        yield 'too large values' => ['1|1e300|-2000000000', [1, null, null]];
        yield 'only separators' => ['||', null];
        yield 'text' => ['abc', null];
        yield 'empty text' => ['', null];
        yield 'missing' => [null, null];
        yield 'number instead of a series' => [5, null];
    }

    public function testMaximumLimitsTheValues(): void
    {
        $row = StoredSeries::withNumericValues([
            'series' => '1|10|11',
        ], ['series'], 10.0);

        $this->assertSame([1, 10, null], $row['series']);
    }

    public function testDecreasingValuesAndGapsKeepThePreviousValue(): void
    {
        $row = StoredSeries::withoutDecreasingValues([
            'time' => [null, 5, 3, null, 8],
            'distance' => null,
        ], ['time', 'distance']);

        $this->assertSame([0, 5, 5, 5, 8], $row['time']);
        $this->assertNull($row['distance']);
    }

    public function testSeriesWithUnexpectedSizesAreRemovedOrAdjusted(): void
    {
        $row = StoredSeries::withEqualSizes([
            'first' => [1, 2, 3],
            'second' => [4, 5, 6],
            'one more' => [6, 7, 8, 9],
            'one less' => [1, 2],
            'different' => [1, 2, 3, 4, 5, 6],
            'missing' => null,
        ], ['first', 'second', 'one more', 'one less', 'different', 'missing']);

        $this->assertSame([
            'first' => [1, 2, 3],
            'second' => [4, 5, 6],
            'one more' => [7, 8, 9],
            'one less' => [1, 1, 2],
            'different' => null,
            'missing' => null,
        ], $row);
    }

    public function testRowWithoutSeriesIsUnchanged(): void
    {
        $this->assertSame([
            'first' => null,
        ], StoredSeries::withEqualSizes([
            'first' => null,
        ], ['first', 'second']));
    }

    public function testTrackdataIgnoresImpossibleTimesAndDistances(): void
    {
        $trackdata = TrackSeries::fromDatabase([
            TrackSeries::TIME => '0|10|99999999|30',
            TrackSeries::DISTANCE => '0|0.1|99999999|0.3',
            TrackSeries::HEARTRATE => '120|x|140|150',
            TrackSeries::CADENCE => '90|90',
        ]);

        $this->assertSame([0, 10, 10, 30], $trackdata->time());
        $this->assertSame(30, $trackdata->totalTime());
        $this->assertSame([0, 0.1, 0.1, 0.3], $trackdata->distance());
        $this->assertSame(0.3, $trackdata->totalDistance());
        $this->assertSame([120, null, 140, 150], $trackdata->get(TrackSeries::HEARTRATE));
        $this->assertFalse($trackdata->has(TrackSeries::CADENCE));
    }

    public function testTrackdataWithoutDistancesHasNoTotalDistance(): void
    {
        $this->assertSame(0.0, TrackSeries::fromDatabase([])->totalDistance());
    }

    public function testTrackdataIgnoresInvalidPauses(): void
    {
        $trackdata = TrackSeries::fromDatabase([
            TrackSeries::PAUSES => '[1, {"time": 60, "duration": 10}]',
        ]);

        $this->assertCount(1, $trackdata->pauses());
    }

    public function testRouteReplacesInvalidGeohashesByThePreviousPosition(): void
    {
        $route = RouteSeries::fromDatabase([
            RouteSeries::GEOHASHES => 'u0v90mey4wr9|!|aaaa|u0v90xh7kdtg',
        ]);

        $this->assertSame(['u0v90mey4wr9', 'u0v90mey4wr9', 'u0v90mey4wr9', 'u0v90xh7kdtg'], $route->get(RouteSeries::GEOHASHES));
    }

    public function testRouteWithoutValidGeohashesHasNoPositionData(): void
    {
        $this->assertFalse(RouteSeries::fromDatabase([
            RouteSeries::GEOHASHES => '!|!',
        ])->hasPositionData());
    }

    public function testLongerCorrectedElevationsAreCutToTheRoute(): void
    {
        $route = RouteSeries::fromDatabase([
            RouteSeries::GEOHASHES => 'u0v90mey4wr9|u0v90rp9092c',
            RouteSeries::ELEVATIONS_CORRECTED => '100|101|102|103',
        ]);

        $this->assertSame([100, 101], $route->elevationsCorrected());
    }

    public function testElevationsAreKeptIfTheGeohashesAreIncomplete(): void
    {
        $route = RouteSeries::fromDatabase([
            RouteSeries::GEOHASHES => 'u0v90mey4wr9|u0v90rp9092c',
            RouteSeries::ELEVATIONS_ORIGINAL => '90|91|92|93',
            RouteSeries::ELEVATIONS_CORRECTED => '100|101|102|103',
        ]);

        $this->assertFalse($route->hasPositionData());
        $this->assertSame([90, 91, 92, 93], $route->elevationsOriginal());
        $this->assertSame([100, 101, 102, 103], $route->elevationsCorrected());
    }

    public function testUnknownStrokeTypesAreFreestyle(): void
    {
        $swimdata = SwimSeries::fromDatabase([
            SwimSeries::STROKE => '10|11|12',
            SwimSeries::STROKETYPE => StrokeType::Breast->value . '|77|x',
        ]);

        $this->assertSame([StrokeType::Breast->value, StrokeType::Freestyle->value, StrokeType::Freestyle->value], $swimdata->stroketype());
    }

    public function testHeartRateVariabilityOnlyContainsPositiveIntervals(): void
    {
        $this->assertSame([500, 510], HrvSeries::fromDatabase([
            HrvSeries::DATA => '500|0|-5||510',
        ])->data());
        $this->assertTrue(HrvSeries::fromDatabase([
            HrvSeries::DATA => '0|0',
        ])->isEmpty());
    }
}
