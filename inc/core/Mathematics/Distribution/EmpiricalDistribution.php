<?php

declare(strict_types=1);

namespace Runalyze\Mathematics\Distribution;

/**
 * Empirical distribution
 *
 * Distribution that will be determined by an array of data points.
 */
class EmpiricalDistribution extends AbstractDistribution
{
    /**
     * @var array<int|string, float|int>
     */
    protected array $Histogram;

    /**
     * @param array<int|string, float|int|numeric-string|null> $data array of data points
     */
    public function __construct(array $data)
    {
        $this->Histogram = array_count_values(array_map(
            strval(...),
            array_filter($data, static fn (float|int|string|null $value): bool => $value !== null)
        ));
    }

    /**
     * @param array<int|string, float|int> $histogram ['value' => 'num', ...]
     */
    public static function fromHistogram(array $histogram): self
    {
        $distribution = new self([]);
        $distribution->Histogram = $histogram;

        return $distribution;
    }

    /**
     * @return array<int|string, float|int>
     */
    public function histogram(): array
    {
        return $this->Histogram;
    }
}
