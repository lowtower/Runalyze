<?php

declare(strict_types=1);

namespace App\Tests\Component\Map;

use App\Component\Map\ExplorerTiles;
use App\Component\Map\ExplorerTileSize;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class ExplorerTilesTest extends TestCase
{
    public function testTileHasTheNumberOfTheOnlineMap(): void
    {
        // https://tile.openstreetmap.org/17/70406/42987.png and 14/8800/5373.png show the Brandenburg Gate.
        [$smallTile] = ExplorerTiles::visitedBy([52.5163], [13.3777]);

        $this->assertSame(70406 * ExplorerTiles::ROWS + 42987, ExplorerTileSize::Small->containing($smallTile));
        $this->assertSame(8800 * ExplorerTiles::ROWS + 5373, ExplorerTileSize::Large->containing($smallTile));
    }

    public function testEachVisitedTileIsListedOnce(): void
    {
        $this->assertSame(
            ExplorerTiles::visitedBy([52.5163, 52.5163], [13.3777, 13.4777]),
            ExplorerTiles::visitedBy([52.5163, 52.5164, 52.5163, 52.5163], [13.3777, 13.3778, 13.4777, 13.3777])
        );
    }

    public function testIgnoresPositionsOutsideOfTheMapAndWithoutLongitude(): void
    {
        $this->assertSame([], ExplorerTiles::visitedBy([86.0, -89.0, 52.0], [13.0, 13.0]));
    }

    #[TestWith([ExplorerTileSize::Large])]
    #[TestWith([ExplorerTileSize::Small])]
    public function testBoundsContainThePosition(ExplorerTileSize $size): void
    {
        $tiles = new ExplorerTiles([], $size);
        $tile = $size->containing(ExplorerTiles::visitedBy([-33.8568], [151.2153])[0]);
        [$south, $west, $north, $east] = $tiles->bounds($tile);

        $this->assertGreaterThan($south, -33.8568);
        $this->assertLessThan($north, -33.8568);
        $this->assertGreaterThan($west, 151.2153);
        $this->assertLessThan($east, 151.2153);
        $this->assertEqualsWithDelta(3 * ($east - $west), $tiles->bounds($tile, 3)[3] - $west, 0.0001);
        $this->assertEqualsWithDelta(3 * ($north - $south), $north - $tiles->bounds($tile, 3)[0], 0.0001);
    }

    #[TestWith([ExplorerTileSize::Large, 1.489])]
    #[TestWith([ExplorerTileSize::Small, 0.186])]
    public function testSideLengthDependsOnTheSizeAndTheLatitude(ExplorerTileSize $size, float $expected): void
    {
        $tiles = new ExplorerTiles([], $size);
        $berlin = $size->containing(ExplorerTiles::visitedBy([52.5163], [13.3777])[0]);
        $equator = $size->containing(ExplorerTiles::visitedBy([0.01], [13.3777])[0]);

        $this->assertEqualsWithDelta($expected, $tiles->sideLength($berlin, 1), 0.002);
        $this->assertEqualsWithDelta(3 * $expected, $tiles->sideLength($berlin, 3), 0.005);
        $this->assertEqualsWithDelta($expected / cos(deg2rad(52.5163)), $tiles->sideLength($equator, 1), 0.005);
    }

    public function testFindsTheLargestSquare(): void
    {
        $tiles = $this->tiles([
            'XX....',
            'XXXXX.',
            '..XXXX',
            '.XXXX.',
        ]);

        $this->assertSame(15, $tiles->count());
        $this->assertSame([
            'tile' => $this->tile(2, 1),
            'size' => 3,
        ], $tiles->largestSquare());
    }

    public function testFindsTheLargestConnectedClusterOfSurroundedTiles(): void
    {
        $tiles = $this->tiles([
            '.X..XX.',
            'XXXXXXX',
            '.X.XXXX',
            '....XX.',
        ]);

        $cluster = $tiles->largestCluster();
        sort($cluster);

        $this->assertSame([$this->tile(4, 1), $this->tile(4, 2), $this->tile(5, 1), $this->tile(5, 2)], $cluster);
    }

    public function testNothingIsVisited(): void
    {
        $tiles = new ExplorerTiles([], ExplorerTileSize::Large);

        $this->assertSame([0, null, [], []], [$tiles->count(), $tiles->largestSquare(), $tiles->largestCluster(), $tiles->tiles()]);
    }

    /**
     * @param list<string> $rows
     */
    private function tiles(array $rows): ExplorerTiles
    {
        $tiles = [];
        foreach ($rows as $row => $columns) {
            foreach (str_split($columns) as $column => $character) {
                if ($character === 'X') {
                    $tiles[] = $this->tile($column, $row);
                }
            }
        }

        return new ExplorerTiles($tiles, ExplorerTileSize::Large);
    }

    private function tile(int $column, int $row): int
    {
        return (100 + $column) * ExplorerTiles::ROWS + 100 + $row;
    }
}
