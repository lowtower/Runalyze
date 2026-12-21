<?php

namespace Runalyze\Calculation\Route;

use Runalyze\Calculation\Math\MovingAverage\Kernel\AbstractKernel;
use Runalyze\Calculation\Math\MovingAverage\WithKernel;
use Runalyze\Mathematics\Numerics\Derivative;
use Runalyze\Model;

class Gradient
{
    /**
     * @var array<int, float|int|numeric-string|null>
     */
    protected array $Elevation = [];

    /**
     * @var array<int, float|int|numeric-string|null>
     */
    protected array $Distance = [];

    /**
     * @var array<int, float|int>
     */
    protected array $Gradient = [];

    protected ?AbstractKernel $MovingAverageKernel = null;

    /**
     * @param array<int, float|int|numeric-string|null> $distance
     * @param array<int, float|int|numeric-string|null> $elevation
     */
    public function __construct(array $elevation = [], array $distance = [])
    {
        if ($elevation !== [] && $distance !== []) {
            $this->setData($elevation, $distance);
        }
    }

    /**
     * @param array<int, float|int|numeric-string|null> $distance
     * @param array<int, float|int|numeric-string|null> $elevation
     * @throws \InvalidArgumentException
     */
    public function setData(array $elevation, array $distance): void
    {
        if (count($elevation) !== count($distance)) {
            throw new \InvalidArgumentException('Input arrays must be of same size.');
        }

        $this->Elevation = $elevation;
        $this->Distance = $distance;
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function setDataFrom(Model\Route\Entity $route, Model\Trackdata\Entity $trackdata): void
    {
        if (! $route->hasElevations() || ! $trackdata->has(Model\Trackdata\Entity::DISTANCE)) {
            throw new \InvalidArgumentException('Route must have elevations and trackdata must have distances.');
        }

        $this->Elevation = $route->elevations();
        $this->Distance = $trackdata->distance();
    }

    /**
     * @param AbstractKernel $kernel the kernel will be applied to elevation data only without using distance as index
     */
    public function setMovingAverageKernel(AbstractKernel $kernel): void
    {
        $this->MovingAverageKernel = $kernel;
    }

    public function calculate(): void
    {
        if ($this->Elevation === []) {
            return;
        }

        $elevation = $this->interpolateMissingElevations();

        $this->applyMovingAverage($elevation);

        $this->Gradient = array_map(fn (float|int $value): float => $value / 10, new Derivative()->calculate(
            $elevation,
            $this->Distance
        ));
    }

    /**
     * Gaps are interpolated linearly by distance. Gaps at the start or end use the nearest known elevation.
     *
     * @return array<int, float|int|numeric-string>
     */
    private function interpolateMissingElevations(): array
    {
        $known = array_filter($this->Elevation, static fn (float|int|string|null $elevation): bool => $elevation !== null);

        if ($known === []) {
            return array_fill(0, count($this->Elevation), 0);
        }

        if (count($known) === count($this->Elevation)) {
            return $known;
        }

        $elevations = [];
        $previousIndex = array_key_first($known);

        foreach (array_keys($known) as $nextIndex) {
            for ($index = count($elevations); $index < $nextIndex; ++$index) {
                $elevations[] = $this->interpolateElevation($index, $previousIndex, $nextIndex, $known);
            }

            $elevations[] = $known[$nextIndex];
            $previousIndex = $nextIndex;
        }

        return array_pad($elevations, count($this->Elevation), $known[$previousIndex]);
    }

    /**
     * @param array<int, float|int|numeric-string> $known
     */
    private function interpolateElevation(int $index, int $previousIndex, int $nextIndex, array $known): float
    {
        $start = (float) $known[$previousIndex];
        $segment = (float) $this->Distance[$nextIndex] - (float) $this->Distance[$previousIndex];

        if ($this->Distance[$index] === null || $segment <= 0.0) {
            return $start;
        }

        $fraction = ((float) $this->Distance[$index] - (float) $this->Distance[$previousIndex]) / $segment;

        return $start + $fraction * ((float) $known[$nextIndex] - $start);
    }

    /**
     * @param array<int, float|int|numeric-string|null> $elevation
     */
    protected function applyMovingAverage(array &$elevation): void
    {
        if ($this->MovingAverageKernel instanceof \Runalyze\Calculation\Math\MovingAverage\Kernel\AbstractKernel) {
            $movingAverage = new WithKernel($elevation);
            $movingAverage->setKernel($this->MovingAverageKernel);
            $movingAverage->calculate();

            $elevation = $movingAverage->movingAverage();
        }
    }

    /**
     * @return array<int, float|int>
     */
    public function getSeries(): array
    {
        return $this->Gradient;
    }
}
