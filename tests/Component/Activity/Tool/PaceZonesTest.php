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
}
