<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Running;

/**
 * Grade adjusted pace based on a study by Alberto E. Minetti on the energy cost of walking and running at extreme slopes.
 *
 * @see Minetti, A. E. et al. (2002). Energy cost of walking and running at extreme uphill and downhill slopes.
 *      Journal of Applied Physiology 93, 1039-1046, http://jap.physiology.org/content/93/3/1039.full
 */
final class Minetti
{
    private const float TIME_ADJUSTMENT_EXPONENT = 0.83;

    /**
     * @param float $gradient [-1.00 1.00]
     * @return float factor for the time spent running a given distance with that gradient
     */
    public function getTimeFactor(float $gradient): float
    {
        $energyCost = $this->getEnergyCost($gradient);

        return $energyCost > 0.0 ? (1.0 / $energyCost) ** self::TIME_ADJUSTMENT_EXPONENT : 0.0;
    }

    /**
     * @param float $gradient [-1.00 1.00]
     * @return float relative to flat ground
     */
    public function getEnergyCost(float $gradient): float
    {
        return 1.0 + ($gradient * (19.5 + $gradient * (46.3 + $gradient * (-43.3 + $gradient * (-30.4 + $gradient * 155.4))))) / 3.6;
    }
}
