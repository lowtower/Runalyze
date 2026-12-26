<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Running;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\BasicEndurance;

final readonly class MarathonShape
{
    private float $effectiveVO2max;

    /**
     * @param float $effectiveVO2max [ml/kg/min]
     */
    public function __construct(
        float $effectiveVO2max,
        private BasicEndurance $configuration
    ) {
        $this->effectiveVO2max = max($effectiveVO2max, BasicEndurance::MINIMAL_EFFECTIVE_VO2MAX);
    }

    /**
     * @param float $totalDistanceInTimePeriod [km]
     * @param float $totalWeightedRelativeLongJogPoints one point per week matches the target
     * @return int [0, inf)
     */
    public function getShapeFor(float $totalDistanceInTimePeriod, float $totalWeightedRelativeLongJogPoints, ?int $numberOfDaysSinceFirstActivity = null): int
    {
        $percentageWeekly = $totalDistanceInTimePeriod * 7.0 / $this->configuration->getDaysToConsiderForWeeklyMileage($numberOfDaysSinceFirstActivity) / $this->getTargetForWeeklyMileage();
        $percentageLongJogs = $totalWeightedRelativeLongJogPoints * 7.0 / $this->configuration->getDaysToConsiderForLongJogs();

        return (int) round(100.0 * (
            $percentageWeekly * $this->configuration->getPercentageForWeeklyMileage()
            + $percentageLongJogs * $this->configuration->getPercentageForLongJogs()
        ));
    }

    /**
     * @return float [km]
     */
    public function getTargetForWeeklyMileage(): float
    {
        return $this->effectiveVO2max ** 1.135;
    }

    /**
     * @return float [km]
     */
    public function getTargetForLongJogEachWeek(): float
    {
        return log($this->effectiveVO2max / 4.0) * 12.0;
    }
}
