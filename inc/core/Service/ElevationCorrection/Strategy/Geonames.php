<?php

namespace Runalyze\Service\ElevationCorrection\Strategy;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Runalyze\Service\ElevationCorrection\Exception\InvalidResponseException;
use Runalyze\Service\ElevationCorrection\Exception\OverQueryLimitException;
use Runalyze\Service\ElevationCorrection\Exception\StrategyException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Elevation corrector strategy: secure.geonames.org
 *
 * We use SRTM3 data from GeoNames.
 * ASTER data (resolution of 30m) are available but are not processed (i.e. contain holes).
 * GTOPO30 data have a resolution of only 1 km.
 *
 * @see http://www.geonames.org/export/web-services.html#srtm3
 * @see http://www.geonames.org/export/credits.html
 * @see http://www.geonames.org/export/webservice-exception.html
 */
#[WithMonologChannel('external_services')]
class Geonames extends AbstractStrategyFromExternalAPI
{
    use GuessUnknownValuesTrait;

    private const int UNKNOWN_ELEVATION = -32768;

    private const int LOWEST_ELEVATION = -500;

    private const int HIGHEST_ELEVATION = 9000;

    public function __construct(
        protected string $GeonamesUsername,
        HttpClientInterface $client,
        LoggerInterface $logger = new NullLogger()
    ) {
        parent::__construct($client, $logger);
    }

    public function isPossible(): bool
    {
        return $this->GeonamesUsername !== '';
    }

    public function loadAltitudeData(array $latitudes, array $longitudes): ?array
    {
        $altitudes = parent::loadAltitudeData($latitudes, $longitudes);

        if ($altitudes === null || array_all($altitudes, static fn (?int $altitude): bool => $altitude === self::UNKNOWN_ELEVATION)) {
            return null;
        }

        return $this->guessUnknown($altitudes, self::UNKNOWN_ELEVATION);
    }

    /**
     * @return int[]
     *
     * @throws StrategyException
     */
    protected function fetchElevationFor(array $latitudes, array $longitudes): array
    {
        $response = $this->tryToLoadJsonFromUrl($this->getUrlFor($latitudes, $longitudes));

        $elevations = array_values($response['geonames']);

        if (count($elevations) !== count($latitudes)) {
            throw new InvalidResponseException('Geonames returned another number of elevations than requested.');
        }

        return array_map($this->elevationFrom(...), $elevations);
    }

    private function elevationFrom(mixed $point): int
    {
        $elevation = is_array($point) ? $point['srtm3'] ?? null : null;

        return is_numeric($elevation) && $elevation >= self::LOWEST_ELEVATION && $elevation <= self::HIGHEST_ELEVATION
            ? (int) $elevation
            : self::UNKNOWN_ELEVATION;
    }

    /**
     * @param array<string, mixed> $json
     */
    protected function checkApiResult(array $json): bool
    {
        if (is_array($json['status'] ?? null) && isset($json['status']['value'])) {
            if (is_string($json['status']['message'] ?? null)) {
                $this->logger->warning(sprintf('Geonames request failed: %s', $json['status']['message']));
            }

            if ((int) $json['status']['value'] === 10) {
                throw new StrategyException('Invalid user id for geonames.');
            }

            throw new OverQueryLimitException('Geonames request failed: limit of credits reached.');
        }

        if (! isset($json['geonames']) || ! is_array($json['geonames'])) {
            throw new InvalidResponseException('Geonames returned malformed code.');
        }

        return true;
    }

    /**
     * @param float[] $latitudes
     * @param float[] $longitudes
     */
    protected function getUrlFor(array $latitudes, array $longitudes): string
    {
        return sprintf(
            'https://secure.geonames.org/srtm3JSON?lats=%s&lngs=%s&username=%s',
            implode(',', $latitudes),
            implode(',', $longitudes),
            $this->GeonamesUsername
        );
    }
}
