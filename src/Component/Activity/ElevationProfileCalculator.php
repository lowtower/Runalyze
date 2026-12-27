<?php

declare(strict_types=1);

namespace App\Component\Activity;

use App\Component\Activity\Elevation\Strategy;
use App\Component\Activity\Elevation\Strategy\AbstractStrategy;
use App\Component\Configuration\Parameter\ElevationMethod;
use TypeError;

/**
 * @author Hannes Christiansen
 */
final class ElevationProfileCalculator
{
    private ?AbstractStrategy $Strategy = null;

    /**
     * @var array<int, int|float>
     */
    private array $UpDownPoints = [];

    private int $Up = 0;

    private int $Down = 0;

    /**
     * @var array<int, int|float|numeric-string|null>
     */
    private readonly array $ElevationPoints;

    /**
     * @param array<int, int|float|numeric-string|null> $elevationPoints Unknown points are null.
     */
    public function __construct(
        array $elevationPoints,
        private ElevationMethod $Method,
        private int $Threshold
    ) {
        $this->ElevationPoints = $this->fillGaps($elevationPoints);
    }

    public function setThreshold(int $threshold): void
    {
        $this->Threshold = $threshold;
    }

    public function setMethod(ElevationMethod $Method): void
    {
        $this->Method = $Method;
    }

    public function totalElevation(): int
    {
        return max($this->Up, $this->Down);
    }

    public function elevationUp(): int
    {
        return $this->Up;
    }

    public function elevationDown(): int
    {
        return $this->Down;
    }

    public function calculate(): void
    {
        $this->chooseStrategy();

        if ($this->ElevationPoints !== []) {
            $this->runStrategy($this->strategy());

            $this->Up = (int) array_sum(array_filter($this->UpDownPoints, static fn (int|float $value): bool => $value > 0));
            $this->Down = (int) (-1 * array_sum(array_filter($this->UpDownPoints, static fn (int|float $value): bool => $value < 0)));
        }
    }

    /**
     * Unknown points get the previous known elevation, leading ones the first known elevation.
     *
     * @param array<int, int|float|numeric-string|null> $elevationPoints
     * @return array<int, int|float|numeric-string|null>
     */
    private function fillGaps(array $elevationPoints): array
    {
        $lastKnown = array_find($elevationPoints, static fn (int|float|string|null $elevation): bool => $elevation !== null);

        foreach ($elevationPoints as $i => $elevation) {
            $lastKnown = $elevation ?? $lastKnown;
            $elevationPoints[$i] = $lastKnown;
        }

        return $elevationPoints;
    }

    private function chooseStrategy(): void
    {
        if ($this->Method->usesThreshold()) {
            $this->Strategy = new Strategy\Threshold($this->ElevationPoints, $this->Threshold);
        } elseif ($this->Method->usesDouglasPeucker()) {
            $this->Strategy = new Strategy\DouglasPeucker($this->ElevationPoints, $this->Threshold);
        } elseif ($this->Method->usesReumannWitkam()) {
            $this->Strategy = new Strategy\ReumannWitkam($this->ElevationPoints, $this->Threshold);
        } else {
            $this->Strategy = new Strategy\NoSmoothing($this->ElevationPoints);
        }
    }

    private function runStrategy(AbstractStrategy $strategy): void
    {
        $strategy->runSmoothing();
        $smoothedData = $strategy->smoothedData();

        $num = count($smoothedData);
        $this->UpDownPoints = [];

        for ($i = 1; $i < $num; ++$i) {
            $this->UpDownPoints[$i - 1] = ($smoothedData[$i] ?? 0) - ($smoothedData[$i - 1] ?? 0);
        }
    }

    /**
     * @throws TypeError if no calculation has been performed
     */
    public function strategy(): AbstractStrategy
    {
        return $this->Strategy ?? throw new TypeError('Calculate elevation before accessing the smoothing strategy.');
    }
}
