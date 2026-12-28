<?php

namespace App\Model\Trackdata\Climb;

class ClimbProfile implements \Countable
{
    /**
     * @var float [m]
     */
    public const float DEFAULT_SEGMENT_LENGTH = 0.2;

    /**
     * @var float[] [km]
     */
    protected array $Distances;

    /**
     * @var array<float|int> [m]
     */
    protected array $Elevations;

    /**
     * @param float[] $distances [km]
     * @param array<float|int> $elevations [m]
     *
     * @throws \InvalidArgumentException
     */
    public function __construct(array $distances = [], array $elevations = [])
    {
        if (count($distances) !== count($elevations)) {
            throw new \InvalidArgumentException('Distances and elevations must be of same size.');
        }

        $this->Distances = $distances;
        $this->Elevations = $elevations;
    }

    /**
     * @param float $distance [km]
     * @param float|int $elevation [m]
     *
     * @throws \InvalidArgumentException
     */
    public function addSegment($distance, $elevation): void
    {
        if ($distance <= 0.0) {
            throw new \InvalidArgumentException('Distance must be positive.');
        }

        $this->Distances[] = $distance;
        $this->Elevations[] = $elevation;
    }

    public function count(): int
    {
        return count($this->Distances);
    }

    /**
     * @return float[] [km]
     */
    public function getDistances(): array
    {
        return $this->Distances;
    }

    /**
     * @return array<float|int> [m]
     */
    public function getElevations(): array
    {
        return $this->Elevations;
    }

    /**
     * @return float[] [0.00 .. 1.00]
     */
    public function getGradients(): array
    {
        return array_map(fn (float $distance, float $elevation): float => $elevation / $distance / 1000, $this->Distances, $this->Elevations);
    }

    /**
     * @return array<array{float, float}> [[distance in km, gradient in 0.00 .. 1.00], ...]
     */
    public function getDistancesWithGradients(): array
    {
        return array_map(fn (float $distance, float $elevation): array => [$distance, $elevation / $distance / 1000], $this->Distances, $this->Elevations);
    }

    /**
     * Samples without a distance or an elevation are skipped.
     *
     * @param array<int, mixed> $distances
     * @param array<int, mixed> $elevations
     * @param float $segmentLength
     */
    public static function getClimbProfileFor(array $distances, array $elevations, $segmentLength = self::DEFAULT_SEGMENT_LENGTH): self
    {
        $profile = new self();

        $num = count($distances);

        if (count($elevations) !== $num) {
            throw new \InvalidArgumentException(sprintf('Arrays must be of same size. (size(distances) = %u, size(elevations) = %u)', $num, count($elevations)));
        }

        $knownSamples = array_filter(
            array_map(null, $distances, $elevations),
            static fn (array $sample): bool => $sample[0] !== null && $sample[1] !== null
        );
        $distances = array_column($knownSamples, 0);
        $elevations = array_column($knownSamples, 1);
        $num = count($distances);
        $lastIndex = 0;
        $currentIndex = 1;

        while ($currentIndex < $num) {
            if ($segmentLength <= $distances[$currentIndex] - $distances[$lastIndex]) {
                $profile->addSegment($distances[$currentIndex] - $distances[$lastIndex], $elevations[$currentIndex] - $elevations[$lastIndex]);
                $lastIndex = $currentIndex;
            }

            $currentIndex++;
        }

        if ($currentIndex > $lastIndex + 1 && $distances[$currentIndex - 1] - $distances[$lastIndex] > 0.0) {
            $profile->addSegment($distances[$currentIndex - 1] - $distances[$lastIndex], $elevations[$currentIndex - 1] - $elevations[$lastIndex]);
        }

        return $profile;
    }
}
