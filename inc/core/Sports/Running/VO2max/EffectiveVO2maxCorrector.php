<?php

declare(strict_types=1);

namespace Runalyze\Sports\Running\VO2max;

use Runalyze\Model\Activity;

class EffectiveVO2maxCorrector
{
    public function __construct(
        protected float $Factor = 1.0,
    ) {}

    public function factor(): float
    {
        return $this->Factor;
    }

    /**
     * Calculate factor from activity
     *
     * Simply calculates the ratio of vo2max by time and by heart rate.
     * This method does not regard any other correction (e.g. elevation, ...).
     */
    public function fromActivity(Activity\Entity $activity): float
    {
        if ($activity->vo2maxByHeartRate() > 0.0) {
            $this->Factor = $activity->vo2maxByTime() / $activity->vo2maxByHeartRate();
        } else {
            $this->Factor = 1.0;
        }

        return $this->Factor;
    }
}
