<?php

declare(strict_types=1);

namespace App\Component\Activity\Intensity;

/**
 * Time in the three zones below, between and above the two thresholds.
 *
 * @see https://pmc.ncbi.nlm.nih.gov/articles/PMC6582670 Treff et al. 2019
 */
final readonly class IntensityDistribution
{
    public const float POLARIZED_ABOVE = 2.0;

    /**
     * Replaces an empty second zone in the polarization index
     */
    private const float MINIMAL_SHARE = 0.01;

    /**
     * @param int $low [s]
     * @param int $moderate [s]
     * @param int $high [s]
     */
    public function __construct(
        public int $low = 0,
        public int $moderate = 0,
        public int $high = 0
    ) {}

    /**
     * @param array<int, int> $histogram seconds by heart rate [bpm]
     * @param int $firstThreshold [bpm]
     * @param int $secondThreshold [bpm]
     */
    public static function fromHistogram(array $histogram, int $firstThreshold, int $secondThreshold): self
    {
        $low = 0;
        $moderate = 0;
        $high = 0;
        foreach ($histogram as $heartRate => $seconds) {
            if ($heartRate < $firstThreshold) {
                $low += $seconds;
            } elseif ($heartRate < $secondThreshold) {
                $moderate += $seconds;
            } else {
                $high += $seconds;
            }
        }

        return new self($low, $moderate, $high);
    }

    public function plus(self $other): self
    {
        return new self($this->low + $other->low, $this->moderate + $other->moderate, $this->high + $other->high);
    }

    public function total(): int
    {
        return $this->low + $this->moderate + $this->high;
    }

    /**
     * @return array{float, float, float} between 0 and 1, lowest zone first
     */
    public function shares(): array
    {
        $total = max(1, $this->total());

        return [$this->low / $total, $this->moderate / $total, $this->high / $total];
    }

    /**
     * @return float|null null if it is not defined, because the third zone is larger than the first one
     */
    public function polarizationIndex(): ?float
    {
        if ($this->total() === 0 || $this->high > $this->low) {
            return null;
        }

        if ($this->high === 0) {
            return 0.0;
        }

        [$low, $moderate, $high] = $this->shares();

        return log10($low / ($moderate > 0.0 ? $moderate : self::MINIMAL_SHARE) * $high * 100);
    }
}
