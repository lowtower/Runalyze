<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Model\Prognosis;

/**
 * Competitive Performance Predictor (CPP) by Robert Bock: seconds = K * distance ^ E
 *
 * The documented version does not work, the logarithmic version is from the source code.
 *
 * @see http://www.robert-bock.de/Sport_0/lauf_7/cpp/cpp.html
 * @see http://www.robert-bock.de/Sonstiges/cpp2.htm
 */
final readonly class Bock implements PrognosisInterface
{
    public const float K_LOWER_BOUND = 132.0;

    public const float K_UPPER_BOUND = 1800.0;

    public const float E_LOWER_BOUND = 1.0;

    public const float E_UPPER_BOUND = 2.0;

    private float $k;

    private float $e;

    /**
     * The distances of both results should not be too similar.
     *
     * @param float $distance1 [km]
     * @param float $time1 [s]
     * @param float $distance2 [km]
     * @param float $time2 [s]
     */
    public function __construct(float $distance1 = 0.0, float $time1 = 0.0, float $distance2 = 0.0, float $time2 = 0.0)
    {
        if (min($distance1, $time1, $distance2, $time2) <= 0.0 || $distance1 === $distance2) {
            $this->k = 0.0;
            $this->e = 1.0;

            return;
        }

        $this->e = log($time2 / $time1) / log($distance2 / $distance1);
        $this->k = $time2 * $distance2 ** -$this->e;
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1258
     */
    public function areValuesValid(): bool
    {
        return $this->k > self::K_LOWER_BOUND
            && $this->k < self::K_UPPER_BOUND
            && $this->e > self::E_LOWER_BOUND
            && $this->e < self::E_UPPER_BOUND;
    }

    public function getSeconds(float $distance): float
    {
        $seconds = $this->k * $distance ** $this->e;

        return $distance > 3.0 ? round($seconds) : $seconds;
    }

    public function getK(): float
    {
        return $this->k;
    }

    public function getE(): float
    {
        return $this->e;
    }
}
