<?php

declare(strict_types=1);

namespace App\Tests\Services\RouteNameEvaluation;

use App\Services\RouteNameEvaluation\TrackSimplifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class TrackSimplifierTest extends TestCase
{
    private const float TEN_METERS_NORTH = 0.00009;

    /**
     * @param list<array{float, float}> $track
     * @param list<array{float, float}> $expected
     */
    #[DataProvider('provideTracks')]
    public function testOnlyPointsThatShapeTheTrackRemain(array $track, array $expected): void
    {
        $this->assertSame($expected, new TrackSimplifier()->simplify($track, 5.0, 600));
    }

    /**
     * @return iterable<string, array{list<array{float, float}>, list<array{float, float}>}>
     */
    public static function provideTracks(): iterable
    {
        yield 'no point' => [[], []];
        yield 'single point' => [[[47.0, 11.0]], [[47.0, 11.0]]];
        yield 'straight line' => [
            [[47.0, 11.0], [47.001, 11.0], [47.002, 11.0], [47.003, 11.0]],
            [[47.0, 11.0], [47.003, 11.0]],
        ];
        yield 'corner' => [
            [[47.0, 11.0], [47.001, 11.0], [47.002, 11.0], [47.002, 11.001], [47.002, 11.002]],
            [[47.0, 11.0], [47.002, 11.0], [47.002, 11.002]],
        ];
        yield 'out and back to the start' => [
            [[47.0, 11.0], [47.01, 11.0], [47.02, 11.0], [47.01, 11.0], [47.0, 11.0]],
            [[47.0, 11.0], [47.02, 11.0], [47.0, 11.0]],
        ];
        yield 'out and back past the start' => [
            [[47.0, 11.0], [47.01, 11.0], [47.02, 11.0], [47.01, 11.0], [46.99, 11.0]],
            [[47.0, 11.0], [47.02, 11.0], [46.99, 11.0]],
        ];
        yield 'deviation below the tolerance' => [
            [[47.0, 11.0], [47.0 + self::TEN_METERS_NORTH * 0.4, 11.001], [47.0, 11.002]],
            [[47.0, 11.0], [47.0, 11.002]],
        ];
        yield 'deviation above the tolerance' => [
            [[47.0, 11.0], [47.0 + self::TEN_METERS_NORTH, 11.001], [47.0, 11.002]],
            [[47.0, 11.0], [47.0 + self::TEN_METERS_NORTH, 11.001], [47.0, 11.002]],
        ];
    }

    public function testToleranceGrowsUntilTheTrackFitsTheLimit(): void
    {
        $zigzag = [];
        for ($i = 0; $i < 100; ++$i) {
            $zigzag[] = [47.0 + ($i % 2) * self::TEN_METERS_NORTH, 11.0 + $i * 0.001];
        }

        $this->assertCount(100, new TrackSimplifier()->simplify($zigzag, 5.0, 100));
        $this->assertLessThanOrEqual(50, count(new TrackSimplifier()->simplify($zigzag, 5.0, 50)));
    }
}
