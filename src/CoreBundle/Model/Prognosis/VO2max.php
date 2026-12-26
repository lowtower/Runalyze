<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Model\Prognosis;

use Runalyze\Bundle\CoreBundle\Component\Math\Bisection;
use Runalyze\Bundle\CoreBundle\Component\Running\DanielsGilbertFormula;

/**
 * Prognosis based on VO2max [ml/kg/min]
 *
 * These prognoses are very optimistic for long distances, so they can be adjusted by the marathon shape of the athlete.
 * This adjustment is based on our own intention only.
 */
final readonly class VO2max implements PrognosisInterface
{
    public const int REASONABLE_VO2MAX_MINIMUM = 15;

    public const int REASONABLE_VO2MAX_MAXIMUM = 90;

    /**
     * @param float $effectiveVO2max [ml/kg/min]
     * @param ?float $marathonShape percentage of the optimal marathon training, null for a prognosis without adjustment.
     *                              A good training for an ultramarathon can be greater than 100.
     */
    public function __construct(
        private float $effectiveVO2max,
        private ?float $marathonShape = null
    ) {}

    public function areValuesValid(): bool
    {
        return self::isReasonable($this->effectiveVO2max);
    }

    public function getSeconds(float $distance): ?float
    {
        $vo2max = $this->getAdjustedVO2max($distance);

        if (! self::isReasonable($vo2max)) {
            return null;
        }

        $formula = new DanielsGilbertFormula();

        return new Bisection(
            static fn (float $seconds): float => $formula->estimateFromRaceResult($distance, $seconds)
        )->solve($vo2max, round(2 * 60 * $distance), round(10 * 60 * $distance));
    }

    /**
     * @param float $distance [km]
     * @return float 60 to 100 % of the VO2max, depending on the marathon shape that the distance requires [ml/kg/min]
     */
    public function getAdjustedVO2max(float $distance): float
    {
        if ($this->marathonShape === null) {
            return $this->effectiveVO2max;
        }

        $requiredMarathonShape = $distance ** 1.23;
        $marathonShapeFactor = max(0.0, 1 - ($requiredMarathonShape - $this->marathonShape) / 100.0);

        return $this->effectiveVO2max * min(1.0, 0.6 + 0.4 * $marathonShapeFactor);
    }

    private static function isReasonable(float $vo2max): bool
    {
        return $vo2max >= self::REASONABLE_VO2MAX_MINIMUM && $vo2max <= self::REASONABLE_VO2MAX_MAXIMUM;
    }
}
