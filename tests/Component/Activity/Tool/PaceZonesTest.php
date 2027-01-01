<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Tool;

use App\Component\Activity\Tool\PaceZones;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class PaceZonesTest extends TestCase
{
    public function testFastestZoneIsFirst(): void
    {
        $zones = new PaceZones([[
            'pace' => 360,
        ], [
            'pace' => 240,
        ], [
            'pace' => 300,
        ]]);

        $this->assertSame([240, 300, 360], array_column($zones->zones, 'pace'));
    }

    #[DataProvider('paces')]
    public function testZoneContainsItsPaceAndFasterPaces(int $pace, int $index): void
    {
        $zones = new PaceZones([[
            'pace' => 240,
        ], [
            'pace' => 300,
        ]]);

        $this->assertSame($index, $zones->indexFor($pace));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function paces(): iterable
    {
        yield 'faster than all zones' => [180, 0];
        yield 'pace of the fastest zone' => [240, 0];
        yield 'between both zones' => [241, 1];
        yield 'pace of the slowest zone' => [300, 1];
        yield 'slower than all zones' => [301, 2];
        yield 'without movement' => [0, 2];
    }

    public function testSharesStartWithTheSlowestPaceAndSkipUnusedZones(): void
    {
        $zones = new PaceZones([[
            'pace' => 240,
        ], [
            'pace' => 270,
        ], [
            'pace' => 300,
        ]]);

        $this->assertSame([
            [
                'index' => 3,
                'color' => null,
                'percentage' => 50.0,
            ],
            [
                'index' => 2,
                'color' => 'var(--color-zone-2)',
                'percentage' => 25.0,
            ],
            [
                'index' => 0,
                'color' => 'var(--color-zone-5)',
                'percentage' => 25.0,
            ],
        ], $zones->shares([
            0 => 10,
            200 => 15,
            240 => 5,
            290 => 20,
            400 => 30,
        ]));
    }

    public function testThereAreNoSharesWithoutZonesOrTime(): void
    {
        $this->assertSame([], new PaceZones([])->shares([
            300 => 60,
        ]));
        $this->assertSame([], new PaceZones([[
            'pace' => 300,
        ]])->shares([
            300 => 0,
        ]));
    }
}
