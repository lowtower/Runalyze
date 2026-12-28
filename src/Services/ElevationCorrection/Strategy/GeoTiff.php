<?php

declare(strict_types=1);

namespace App\Services\ElevationCorrection\Strategy;

use App\Services\Import\GeoTiffReader;
use Runalyze\DEM\Reader;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AutoconfigureTag('runalyze.elevation_strategy', [
    'priority' => 200,
])]
class GeoTiff implements StrategyInterface
{
    use GuessUnknownValuesTrait;

    /**
     * @param int $pointsToGroup number of points that get the same elevation, otherwise the total ascent would be much too high
     */
    public function __construct(
        #[Autowire(service: GeoTiffReader::class)]
        private readonly Reader $reader,
        private readonly int $pointsToGroup = 5
    ) {}

    public function isPossible(): bool
    {
        return true;
    }

    public function loadAltitudeData(array $latitudes, array $longitudes): ?array
    {
        if (! $this->reader->hasDataFor($this->getBoundsFor($latitudes, $longitudes))) {
            return null;
        }

        return $this->smoothAltitudes($this->guessUnknown($this->reader->getElevations($latitudes, $longitudes), false));
    }

    /**
     * @param float[] $latitudes
     * @param float[] $longitudes
     *
     * @return list<array{float, float}> latitude and longitude of the corners
     */
    private function getBoundsFor(array $latitudes, array $longitudes): array
    {
        $filteredLatitudes = array_filter($latitudes);
        $filteredLongitudes = array_filter($longitudes);

        if ($filteredLatitudes === [] || $filteredLongitudes === []) {
            return [];
        }

        $minLatitude = min($filteredLatitudes);
        $maxLatitude = max($filteredLatitudes);
        $minLongitude = min($filteredLongitudes);
        $maxLongitude = max($filteredLongitudes);

        return [
            [$minLatitude, $minLongitude],
            [$minLatitude, $maxLongitude],
            [$maxLatitude, $minLongitude],
            [$maxLatitude, $maxLongitude],
        ];
    }

    /**
     * @param list<int|null> $altitudes [m]
     * @return array<int, int|null> [m]
     */
    private function smoothAltitudes(array $altitudes): array
    {
        foreach (array_keys($altitudes) as $index) {
            $altitudes[$index] = $altitudes[$index - $index % $this->pointsToGroup];
        }

        return $altitudes;
    }
}
