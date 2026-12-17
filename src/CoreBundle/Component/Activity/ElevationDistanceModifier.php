<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

/**
 * Adjust a distance in kilometres using correction factors in metres per metre of ascent or descent.
 *
 * @author Hannes Christiansen
 */
final readonly class ElevationDistanceModifier
{
    public function __construct(
        private ?float $distance,
        private ?int $up,
        private ?int $down,
        private int $positiveCorrection,
        private int $negativeCorrection
    ) {}

    public function additionalDistance(): float
    {
        return ($this->positiveCorrection * (int) $this->up + $this->negativeCorrection * (int) $this->down) / 1000;
    }

    public function correctedDistance(): float
    {
        return (float) $this->distance + $this->additionalDistance();
    }
}
