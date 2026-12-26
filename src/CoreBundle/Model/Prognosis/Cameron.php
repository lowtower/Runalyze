<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Model\Prognosis;

/**
 * Prognosis by David Cameron
 *
 * @see http://www.infobarrel.com/Runners_Math_How_to_Predict_Your_Race_Time
 */
final readonly class Cameron implements PrognosisInterface
{
    /**
     * @param float $referenceDistance [km]
     * @param float $referenceTime [s]
     */
    public function __construct(
        private float $referenceDistance = 0.0,
        private float $referenceTime = 0.0
    ) {}

    public function areValuesValid(): bool
    {
        return $this->referenceDistance > 0.0 && $this->referenceTime > 0.0;
    }

    public function getSeconds(float $distance): ?float
    {
        if ($distance <= 0.0 || ! $this->areValuesValid()) {
            return null;
        }

        return $this->referenceTime * $distance / $this->referenceDistance * $this->factorFor($this->referenceDistance) / $this->factorFor($distance);
    }

    private function factorFor(float $distance): float
    {
        $meters = 1000.0 * $distance;

        return 13.49681 - 0.000030363 * $meters + 835.7114 / $meters ** 0.7905;
    }
}
