<?php

declare(strict_types=1);

namespace Runalyze\Mathematics\PointReduction;

abstract class AbstractPointReductionAlgorithm
{
    /**
     * @var array<int, int>
     */
    protected array $ReducedIndices = [];

    /**
     * @return array<int, int>
     */
    public function getReducedIndices(): array
    {
        return $this->ReducedIndices;
    }

    public static function shortestDistance(float $pointX, float $pointY, float $line1x, float $line1y, float $line2x, float $line2y): float
    {
        $lineLength = self::pointDistance($line1x, $line1y, $line2x, $line2y);

        if ($lineLength === 0.0) {
            return self::pointDistance($pointX, $pointY, $line1x, $line1y);
        }

        $t = (($pointX - $line1x) * ($line2x - $line1x) + ($pointY - $line1y) * ($line2y - $line1y)) / ($lineLength * $lineLength);

        if ($t < 0) {
            return self::pointDistance($pointX, $pointY, $line1x, $line1y);
        }

        if ($t > 1) {
            return self::pointDistance($pointX, $pointY, $line2x, $line2y);
        }

        return self::pointDistance($pointX, $pointY, $line1x + $t * ($line2x - $line1x), $line1y + $t * ($line2y - $line1y));
    }

    public static function pointDistance(float $point1x, float $point1y, float $point2x, float $point2y): float
    {
        return sqrt(($point2x - $point1x) * ($point2x - $point1x) + ($point2y - $point1y) * ($point2y - $point1y));
    }
}
