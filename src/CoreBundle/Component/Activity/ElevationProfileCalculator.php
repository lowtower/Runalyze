<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Calculation\Elevation\Strategy;
use Runalyze\Calculation\Elevation\Strategy\AbstractStrategy;
use Runalyze\Parameter\Application\ElevationMethod;
use TypeError;

/**
 * @author Hannes Christiansen
 */
class ElevationProfileCalculator
{
    protected ?AbstractStrategy $Strategy = null;

    /**
     * @var array<int, int|float>
     */
    protected array $UpDownPoints = [];

    protected int $Up = 0;

    protected int $Down = 0;

    /**
     * @param array<mixed> $ElevationPoints
     */
    public function __construct(
        protected array $ElevationPoints,
        protected ElevationMethod $Method,
        protected int $Threshold
    ) {}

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
            $this->runStrategy();

            $this->Up = (int) array_sum(array_filter($this->UpDownPoints, static fn (int|float $value): bool => $value > 0));
            $this->Down = (int) (-1 * array_sum(array_filter($this->UpDownPoints, static fn (int|float $value): bool => $value < 0)));
        }
    }

    protected function chooseStrategy(): void
    {
        if ($this->Method->usesThreshold()) {
            $this->Strategy = new Strategy\Threshold($this->ElevationPoints, $this->Threshold);
        } elseif ($this->Method->usesDouglasPeucker()) {
            $this->Strategy = new Strategy\DouglasPeucker($this->ElevationPoints, $this->Threshold);
        } elseif ($this->Method->usesReumannWitkam()) {
            $this->Strategy = new Strategy\ReumannWitkam($this->ElevationPoints);
        } else {
            $this->Strategy = new Strategy\NoSmoothing($this->ElevationPoints);
        }
    }

    protected function runStrategy(): void
    {
        if ($this->Strategy instanceof Strategy\AbstractStrategy) {
            $this->Strategy->runSmoothing();
            $smoothedData = $this->Strategy->smoothedData();
        } else {
            $smoothedData = $this->ElevationPoints;
        }

        $num = count($smoothedData);
        $this->UpDownPoints = [];

        for ($i = 1; $i < $num; ++$i) {
            $this->UpDownPoints[$i - 1] = $smoothedData[$i] - $smoothedData[$i - 1];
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
