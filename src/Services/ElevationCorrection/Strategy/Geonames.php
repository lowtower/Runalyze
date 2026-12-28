<?php

declare(strict_types=1);

namespace App\Services\ElevationCorrection\Strategy;

use App\Services\ElevationCorrection\Exception\InvalidResponseException;
use App\Services\ElevationCorrection\Exception\NoResponseException;
use App\Services\ElevationCorrection\Exception\OverQueryLimitException;
use App\Services\ElevationCorrection\Exception\StrategyException;
use App\Services\Import\LastExceptionAwareInterface;
use App\Services\PausingHttpClient;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Throwable;

/**
 * We use SRTM3 data from GeoNames.
 * ASTER data (resolution of 30m) are available but are not processed (i.e. contain holes).
 * GTOPO30 data have a resolution of only 1 km.
 *
 * @see https://www.geonames.org/export/web-services.html#srtm3
 * @see https://www.geonames.org/export/credits.html
 * @see https://www.geonames.org/export/webservice-exception.html
 */
#[WithMonologChannel('external_services')]
#[AutoconfigureTag('runalyze.elevation_strategy', [
    'priority' => 100,
])]
class Geonames implements StrategyInterface, LastExceptionAwareInterface
{
    use GuessUnknownValuesTrait;

    private const string URL = 'https://secure.geonames.org/srtm3JSON';

    private const int POINTS_PER_REQUEST = 20;

    /**
     * Daily, hourly and weekly limit of credits
     */
    private const array LIMIT_CODES = [18, 19, 20];

    /**
     * Database timeout and overloaded server
     */
    private const array UNAVAILABLE_CODES = [13, 22];

    private const int UNKNOWN_ELEVATION = -32768;

    private const int LOWEST_ELEVATION = -500;

    private const int HIGHEST_ELEVATION = 9000;

    private ?Throwable $lastException = null;

    /**
     * @param int $pointsToGroup number of points that get the same elevation, multiplied for every started 1,000 points of the route
     */
    public function __construct(
        #[Autowire(param: 'app.geonames_username')]
        private readonly string $username,
        #[Autowire(service: PausingHttpClient::class)]
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly int $pointsToGroup = 5
    ) {}

    public function isPossible(): bool
    {
        return $this->username !== '';
    }

    public function getLastException(): ?Throwable
    {
        return $this->lastException;
    }

    public function loadAltitudeData(array $latitudes, array $longitudes): ?array
    {
        $this->lastException = null;

        try {
            $altitudes = $this->requestGroupedElevations($latitudes, $longitudes);
        } catch (StrategyException $exception) {
            $this->lastException = $exception;

            return null;
        }

        if (array_all($altitudes, static fn (int $altitude): bool => $altitude === self::UNKNOWN_ELEVATION)) {
            return null;
        }

        return $this->guessUnknown($altitudes, self::UNKNOWN_ELEVATION);
    }

    /**
     * @param float[] $latitudes
     * @param float[] $longitudes
     *
     * @return list<int> [m]
     *
     * @throws StrategyException
     */
    private function requestGroupedElevations(array $latitudes, array $longitudes): array
    {
        $numberOfPoints = count($latitudes);
        $groupSize = $this->pointsToGroup * (int) ceil($numberOfPoints / 1000);
        $indices = [];
        $altitudes = [];

        for ($index = 0; $index < $numberOfPoints; $index += $groupSize) {
            $indices[] = $index;
        }

        foreach (array_chunk($indices, self::POINTS_PER_REQUEST) as $chunk) {
            $elevations = $this->requestElevations(
                array_map(static fn (int $index): float => $latitudes[$index], $chunk),
                array_map(static fn (int $index): float => $longitudes[$index], $chunk)
            );

            foreach ($elevations as $elevation) {
                array_push($altitudes, ...array_fill(0, $groupSize, $elevation));
            }
        }

        return array_slice($altitudes, 0, $numberOfPoints);
    }

    /**
     * @param list<float> $latitudes
     * @param list<float> $longitudes
     *
     * @return list<int> [m]
     *
     * @throws StrategyException
     */
    private function requestElevations(array $latitudes, array $longitudes): array
    {
        try {
            $response = $this->httpClient->request('GET', self::URL, [
                'query' => [
                    'lats' => implode(',', $latitudes),
                    'lngs' => implode(',', $longitudes),
                    'username' => $this->username,
                ],
                'extra' => [
                    PausingHttpClient::IS_UNAVAILABLE => fn (ResponseInterface $response): bool => in_array(
                        $this->errorCodeOf($response),
                        [...self::LIMIT_CODES, ...self::UNAVAILABLE_CODES],
                        true
                    ),
                ],
            ]);
            $this->checkErrorCode($this->errorCodeOf($response));
            $elevations = $response->toArray()['geonames'] ?? null;
        } catch (DecodingExceptionInterface $exception) {
            throw new InvalidResponseException('Geonames returned malformed code.', previous: $exception);
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('Elevation request failed.', [
                'exception' => $exception,
            ]);

            throw new NoResponseException($exception->getMessage(), $exception->getCode(), $exception);
        }

        if (! is_array($elevations) || count($elevations) !== count($latitudes)) {
            throw new InvalidResponseException('Geonames did not return one elevation for every requested point.');
        }

        return array_map($this->elevationFrom(...), array_values($elevations));
    }

    /**
     * @throws TransportExceptionInterface
     */
    private function errorCodeOf(ResponseInterface $response): ?int
    {
        try {
            $status = $response->toArray(false)['status'] ?? null;
        } catch (DecodingExceptionInterface) {
            return null;
        }

        $code = is_array($status) ? $status['value'] ?? null : null;

        return is_numeric($code) ? (int) $code : null;
    }

    /**
     * @throws StrategyException if the response contains an error
     */
    private function checkErrorCode(?int $code): void
    {
        if ($code === null) {
            return;
        }

        $this->logger->warning('Geonames request failed with code {code}.', [
            'code' => $code,
        ]);

        throw match (true) {
            in_array($code, self::LIMIT_CODES, true) => new OverQueryLimitException('Geonames request failed: limit of credits reached.'),
            in_array($code, self::UNAVAILABLE_CODES, true) => new NoResponseException('Geonames is overloaded.'),
            default => new InvalidResponseException(sprintf('Geonames rejected the request with code %d.', $code)),
        };
    }

    private function elevationFrom(mixed $point): int
    {
        $elevation = is_array($point) ? $point['srtm3'] ?? null : null;

        return is_numeric($elevation) && $elevation >= self::LOWEST_ELEVATION && $elevation <= self::HIGHEST_ELEVATION
            ? (int) $elevation
            : self::UNKNOWN_ELEVATION;
    }
}
