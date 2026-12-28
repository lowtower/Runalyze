<?php

declare(strict_types=1);

namespace App\Services\ElevationCorrection\Strategy;

use App\Services\ElevationCorrection\Exception\StrategyException;
use App\Services\ElevationCorrection\Exception\TileNotAvailableException;
use App\Services\ElevationCorrection\TerrainTileProvider;
use App\Services\Import\LastExceptionAwareInterface;
use InvalidArgumentException;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;
use Tito10047\HgtReader\HgtReader;
use Tito10047\HgtReader\TileProvider\TileProviderInterface;

/**
 * @see https://registry.opendata.aws/terrain-tiles/
 */
#[WithMonologChannel('external_services')]
#[AutoconfigureTag('runalyze.elevation_strategy', [
    'priority' => 200,
])]
class TerrainTiles implements StrategyInterface, LastExceptionAwareInterface
{
    use GuessUnknownValuesTrait;

    /**
     * The tiles contain the depth of the sea. Lower values are unknown, although a few places on land are lower.
     */
    private const int LOWEST_ELEVATION = -10;

    private const int UNKNOWN_ELEVATION = -32768;

    private ?Throwable $lastException = null;

    /**
     * @param int $pointsToGroup number of points that get the same elevation, otherwise the total ascent would be much too high
     */
    public function __construct(
        #[Autowire(service: TerrainTileProvider::class)]
        private readonly TileProviderInterface $tileProvider,
        private readonly LoggerInterface $logger,
        private readonly int $pointsToGroup = 5
    ) {}

    public function isPossible(): bool
    {
        return true;
    }

    public function getLastException(): ?Throwable
    {
        return $this->lastException;
    }

    /**
     * @param float[] $latitudes
     */
    public function loadAltitudeData(array $latitudes, array $longitudes): ?array
    {
        $this->lastException = null;
        // A new reader for each route closes the files afterwards.
        $reader = new HgtReader($this->tileProvider);

        try {
            $altitudes = array_map(
                fn (float $latitude, float $longitude): int => $this->elevationAt($reader, $latitude, $longitude),
                $latitudes,
                $longitudes
            );
        } catch (TileNotAvailableException $exception) {
            $this->lastException = $exception;

            return null;
        } catch (RuntimeException|InvalidArgumentException $exception) {
            $this->lastException = $exception;
            $this->logger->warning('Terrain tiles could not be used.', [
                'exception' => $exception,
            ]);

            return null;
        }

        if (array_all($altitudes, static fn (int $altitude): bool => $altitude === self::UNKNOWN_ELEVATION)) {
            return null;
        }

        return $this->smoothAltitudes($this->guessUnknown($altitudes, self::UNKNOWN_ELEVATION));
    }

    /**
     * @return int [m]
     *
     * @throws StrategyException if the tile is not available
     */
    private function elevationAt(HgtReader $reader, float $latitude, float $longitude): int
    {
        if ($latitude === 0.0 && $longitude === 0.0) {
            return self::UNKNOWN_ELEVATION;
        }

        $elevation = (int) round($reader->getElevation($latitude, $longitude));

        return $elevation < self::LOWEST_ELEVATION ? self::UNKNOWN_ELEVATION : $elevation;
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
