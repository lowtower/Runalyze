<?php

declare(strict_types=1);

namespace App\Component\Map;

/**
 * The values are zoom levels of online maps.
 */
enum ExplorerTileSize: int
{
    case Large = 14;

    case Small = 17;

    /**
     * @param int $smallTile number of a small tile
     * @return int number of the tile of this size that contains it
     */
    public function containing(int $smallTile): int
    {
        $tilesPerSide = 1 << (self::Small->value - $this->value);

        return intdiv(intdiv($smallTile, ExplorerTiles::ROWS), $tilesPerSide) * ExplorerTiles::ROWS
            + intdiv($smallTile % ExplorerTiles::ROWS, $tilesPerSide);
    }
}
