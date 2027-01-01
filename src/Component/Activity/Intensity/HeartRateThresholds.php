<?php

declare(strict_types=1);

namespace App\Component\Activity\Intensity;

use App\Component\Sport\InternalSport;

/**
 * Rule of thumb for the heart rates of the two lactate or ventilatory thresholds, see the references in the glossary
 */
final readonly class HeartRateThresholds
{
    public int $first;

    public int $second;

    /**
     * @param int $maximum maximal heart rate [bpm]
     * @param int $firstPercentage [%HRmax]
     * @param int $secondPercentage [%HRmax]
     */
    private function __construct(
        public int $maximum,
        public int $firstPercentage,
        public int $secondPercentage
    ) {
        $this->first = (int) round($maximum * $firstPercentage / 100);
        $this->second = (int) round($maximum * $secondPercentage / 100);
    }

    /**
     * The heart rate is lower in cycling than in running, and an account has only one maximal heart rate.
     *
     * @param int $maximum maximal heart rate [bpm]
     * @return self|null null without a maximal heart rate and for sports without reference values
     */
    public static function estimatedFor(?InternalSport $sport, int $maximum): ?self
    {
        return $maximum > 0 ? match ($sport) {
            InternalSport::Running => new self($maximum, 82, 93),
            InternalSport::Cycling, InternalSport::EMtbMountain => new self($maximum, 73, 89),
            default => null,
        } : null;
    }
}
