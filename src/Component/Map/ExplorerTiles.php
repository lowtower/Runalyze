<?php

declare(strict_types=1);

namespace App\Component\Map;

/**
 * Tiles of online maps that were visited. Each tile is one number for its column and row. Routes store the small ones.
 *
 * @see https://wiki.openstreetmap.org/wiki/Slippy_map_tilenames
 */
final readonly class ExplorerTiles
{
    /**
     * Difference between the numbers of two neighboring columns, the same for both sizes
     */
    public const int ROWS = 1 << ExplorerTileSize::Small->value;

    /**
     * Online maps end here [°]
     */
    private const float MAXIMAL_LATITUDE = 85.0511;

    /**
     * Mean radius [km]
     */
    private const float EARTH_RADIUS = 6371.0;

    /**
     * @var array<int, true> ordered by column and row
     */
    private array $tiles;

    /**
     * @param iterable<int> $tiles numbers of tiles of this size
     */
    public function __construct(
        iterable $tiles,
        private ExplorerTileSize $size
    ) {
        $unique = [];
        foreach ($tiles as $tile) {
            $unique[$tile] = true;
        }

        ksort($unique);
        $this->tiles = $unique;
    }

    /**
     * @param array<int, float> $latitudes [°]
     * @param array<int, float> $longitudes [°] with the same keys
     * @return list<int> small tiles
     */
    public static function visitedBy(array $latitudes, array $longitudes): array
    {
        $tiles = [];
        foreach ($latitudes as $index => $latitude) {
            if (isset($longitudes[$index]) && abs($latitude) < self::MAXIMAL_LATITUDE) {
                $column = (int) floor(($longitudes[$index] + 180) / 360 * self::ROWS) % self::ROWS;
                $row = (int) floor((1 - asinh(tan(deg2rad($latitude))) / M_PI) / 2 * self::ROWS);
                $tiles[$column * self::ROWS + $row] = true;
            }
        }

        return array_keys($tiles);
    }

    /**
     * @return list<int>
     */
    public function tiles(): array
    {
        return array_keys($this->tiles);
    }

    public function count(): int
    {
        return count($this->tiles);
    }

    /**
     * @return array{tile: int, size: int}|null its north-western tile and the number of tiles on each side
     */
    public function largestSquare(): ?array
    {
        $sizes = [];
        $largest = null;
        foreach (array_keys($this->tiles) as $tile) {
            // Each tile is the south-eastern corner of a square that extends the squares of its neighbors.
            $size = 1 + min($sizes[$tile - 1] ?? 0, $sizes[$tile - self::ROWS] ?? 0, $sizes[$tile - self::ROWS - 1] ?? 0);
            $sizes[$tile] = $size;
            if ($size > ($largest['size'] ?? 0)) {
                $largest = [
                    'tile' => $tile - ($size - 1) * (self::ROWS + 1),
                    'size' => $size,
                ];
            }
        }

        return $largest;
    }

    /**
     * @return list<int> largest connected group of tiles whose four neighbors are visited
     */
    public function largestCluster(): array
    {
        $surrounded = array_filter(
            $this->tiles,
            fn (int $tile): bool => array_all(self::neighbors($tile), fn (int $neighbor): bool => isset($this->tiles[$neighbor])),
            ARRAY_FILTER_USE_KEY
        );

        $largest = [];
        while ($surrounded !== []) {
            $queue = [array_key_first($surrounded)];
            unset($surrounded[$queue[0]]);
            for ($index = 0; isset($queue[$index]); ++$index) {
                foreach (self::neighbors($queue[$index]) as $neighbor) {
                    if (isset($surrounded[$neighbor])) {
                        unset($surrounded[$neighbor]);
                        $queue[] = $neighbor;
                    }
                }
            }

            if (count($queue) > count($largest)) {
                $largest = $queue;
            }
        }

        return $largest;
    }

    /**
     * @param int $tile north-western tile
     * @param int $size number of tiles on each side
     * @return array{float, float, float, float} south, west, north, east [°]
     */
    public function bounds(int $tile, int $size = 1): array
    {
        $column = intdiv($tile, self::ROWS);
        $row = $tile % self::ROWS;

        return [$this->latitude($row + $size), $this->longitude($column), $this->latitude($row), $this->longitude($column + $size)];
    }

    /**
     * @param int $tile north-western tile
     * @param int $size number of tiles on each side
     * @return float length of each side [km], in the middle for the northern and southern one
     */
    public function sideLength(int $tile, int $size): float
    {
        [$south, , $north] = $this->bounds($tile, $size);

        return deg2rad($north - $south) * self::EARTH_RADIUS;
    }

    /**
     * @return list<int>
     */
    private static function neighbors(int $tile): array
    {
        return [$tile - 1, $tile + 1, $tile - self::ROWS, $tile + self::ROWS];
    }

    private function latitude(int $row): float
    {
        return round(rad2deg(atan(sinh(M_PI * (1 - 2 * $row / (1 << $this->size->value))))), 5);
    }

    private function longitude(int $column): float
    {
        return round($column / (1 << $this->size->value) * 360 - 180, 5);
    }
}
