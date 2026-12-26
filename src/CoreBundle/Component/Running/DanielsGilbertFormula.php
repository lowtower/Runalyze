<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Running;

/**
 * Relation between VO2max [ml/kg/min] and the velocity that can be held for about 11 minutes (100 % of vVO2max)
 *
 * @see J. Daniels, The Conditioning for Distance Running--the Scientific Aspects, John Wiley & Sons, New York, 1978
 * @see T. Noakes, Lore of Running (4th edition), Oxford University Press Southern Africa, 2001
 * @see http://www.simpsonassociatesinc.com/runningmath3.htm
 * @see http://www.had2know.com/health/vo2-max-calculator-racing-daniels-gilbert.html
 */
final class DanielsGilbertFormula
{
    /**
     * Results with another velocity are ignored [m/min]
     */
    private const float MINIMAL_VELOCITY = 50.0;

    private const float MAXIMAL_VELOCITY = 1000.0;

    /**
     * @param ?float $distance [km]
     * @param float $seconds [s]
     * @return float [ml/kg/min], 0 for unrealistic results
     */
    public function estimateFromRaceResult(?float $distance, float $seconds): float
    {
        $minutes = (int) $seconds / 60;
        $velocity = $minutes > 0 ? 1000 * $distance / $minutes : 0.0;

        if ($velocity < self::MINIMAL_VELOCITY || $velocity > self::MAXIMAL_VELOCITY) {
            return 0.0;
        }

        return $this->estimateFromVelocity($velocity) / $this->sustainableProportion($minutes);
    }

    /**
     * @param ?float $distance [km]
     * @param ?float $seconds [s]
     * @param float $relativeHeartRate proportion of the maximal heart rate, 0.0 to 1.0
     * @return float [ml/kg/min]
     */
    public function estimateFromHeartRate(?float $distance, ?float $seconds, float $relativeHeartRate): float
    {
        if ($relativeHeartRate <= 0.0 || $seconds === null || $seconds <= 0.0) {
            return 0.0;
        }

        return $this->estimateFromVelocity(60 * 1000 * $distance / $seconds / self::relativeVelocityAt($relativeHeartRate));
    }

    /**
     * @param float $velocity 100 % of vVO2max [m/min]
     * @return float [ml/kg/min]
     */
    public function estimateFromVelocity(float $velocity): float
    {
        return max(0.0, -4.6 + 0.182253 * $velocity + 0.000104 * $velocity * $velocity);
    }

    /**
     * Inverse of estimateFromVelocity()
     *
     * @param float $vo2max [ml/kg/min]
     * @return float 100 % of vVO2max [m/min]
     */
    public function velocityFor(float $vo2max): float
    {
        return $vo2max > 0.0 ? -876.0 + (876.0 * 876.0 + (4.6 + $vo2max) / 0.000104) ** 0.5 : 0.0;
    }

    /**
     * @param float $vo2max [ml/kg/min]
     * @param float $intensity proportion of the VO2max, typically 0.5 to 1.2
     * @return float [s/km]
     */
    public function paceFor(float $vo2max, float $intensity = 1.0): float
    {
        $velocity = $this->velocityFor($vo2max * $intensity);

        return $velocity > 0.0 ? round(60 * 1000 / $velocity) : 0.0;
    }

    /**
     * This formula is derived via regression from the tables of Daniels.
     *
     * @param float $relativeHeartRate proportion of the maximal heart rate, 0.0 to 1.0
     * @return float proportion of vVO2max, 0.0 to 1.0
     */
    public static function relativeVelocityAt(float $relativeHeartRate): float
    {
        return exp(($relativeHeartRate - 1.00466) / 0.68725);
    }

    /**
     * @return float proportion of the VO2max that can be sustained for the given duration
     */
    private function sustainableProportion(float $minutes): float
    {
        return 0.8 + 0.1894393 * exp(-0.012778 * $minutes) + 0.2989558 * exp(-0.1932605 * $minutes);
    }
}
