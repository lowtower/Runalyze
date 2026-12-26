<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Component\Account\Gender;

/**
 * Energy expenditure depending on the average heart rate, without a known VO2max
 *
 * @see Keytel, L. R., et al.: Prediction of energy expenditure from heart rate monitoring during submaximal exercise,
 *      Journal of Sports Sciences, 2005, https://pubmed.ncbi.nlm.nih.gov/15966347/
 */
final readonly class HeartRateEnergyModel
{
    private const float KILOJOULES_PER_KILOCALORIE = 4.184;

    /**
     * @param float $offset [kcal/h]
     * @param float $slope [kcal/h per bpm]
     */
    private function __construct(
        public float $offset,
        public float $slope
    ) {}

    /**
     * @param float $weight [kg]
     * @param int $age [years]
     */
    public static function forAthlete(Gender $gender, float $weight, int $age): ?self
    {
        return match ($gender) {
            Gender::Male => self::fromKilojoulesPerMinute(-55.0969 + 0.1988 * $weight + 0.2017 * $age, 0.6309),
            Gender::Female => self::fromKilojoulesPerMinute(-20.4022 - 0.1263 * $weight + 0.074 * $age, 0.4472),
            Gender::None => null,
        };
    }

    /**
     * @param int $heartRate [bpm]
     * @param float $duration [s]
     * @return int|null [kcal] null if the heart rate is too low for an estimate
     */
    public function estimate(int $heartRate, float $duration): ?int
    {
        $energy = (int) round(($this->offset + $this->slope * $heartRate) * $duration / 3600);

        return $energy > 0 ? $energy : null;
    }

    private static function fromKilojoulesPerMinute(float $offset, float $slope): self
    {
        $factor = 60 / self::KILOJOULES_PER_KILOCALORIE;

        return new self($offset * $factor, $slope * $factor);
    }
}
