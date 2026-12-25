<?php

declare(strict_types=1);

namespace Runalyze\Calculation\Activity;

use Runalyze\Model\Trackdata;

/**
 * Vertical Ratio Calculator
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\Calculation\Activity
 */
class VerticalRatioCalculator
{
    /**
     * @var float[]|null[]
     */
    protected array $VerticalRatio = [];

    /**
     * Calculator for stride length
     */
    public function __construct(
        protected \Runalyze\Model\Trackdata\Entity $Trackdata
    ) {}

    /**
     * Calculate vertical ratio array
     * @return array<int, float|null> [%o]
     */
    public function calculate(): array
    {
        if (
            ! $this->Trackdata->has(Trackdata\Entity::VERTICAL_OSCILLATION)
            || ! $this->Trackdata->has(Trackdata\Entity::STRIDE_LENGTH)
        ) {
            return [];
        }

        $Oscillation = $this->Trackdata->verticalOscillation();
        $StrideLength = $this->Trackdata->strideLength();
        $Size = $this->Trackdata->num();

        $this->VerticalRatio = [];

        for ($i = 0; $i < $Size; ++$i) {
            if ($StrideLength[$i] > 0 && is_numeric($Oscillation[$i])) {
                $this->VerticalRatio[] = round(100 * $Oscillation[$i] / $StrideLength[$i]);
            } else {
                $this->VerticalRatio[] = null;
            }
        }

        return $this->VerticalRatio;
    }
}
