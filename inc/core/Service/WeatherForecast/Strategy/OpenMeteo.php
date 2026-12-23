<?php

declare(strict_types=1);

namespace Runalyze\Service\WeatherForecast\Strategy;

use DateTime;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Runalyze\Parser\Activity\Common\Data\WeatherData;
use Runalyze\Profile\Weather\Mapping\OpenMeteoMapping;
use Runalyze\Profile\Weather\Source\WeatherSourceProfile;
use Runalyze\Profile\Weather\WeatherConditionProfile;
use Runalyze\Service\WeatherForecast\Location;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

/**
 * Hourly historical weather since 1940, calculated by weather models.
 *
 * @see https://open-meteo.com/en/docs/historical-weather-api
 */
class OpenMeteo implements StrategyInterface, LastExceptionAwareInterface
{
    public const string URL = 'https://archive-api.open-meteo.com/v1/archive';

    private const array VARIABLES = [
        'temperature_2m',
        'relative_humidity_2m',
        'pressure_msl',
        'wind_speed_10m',
        'wind_direction_10m',
        'weather_code',
    ];

    /**
     * Two decimals are about one kilometer, the weather models use a grid of at least nine kilometers.
     */
    private const int COORDINATE_PRECISION = 2;

    private ?Throwable $lastException = null;

    public function __construct(
        private readonly bool $enabled,
        private readonly ?string $proxy,
        private readonly HttpClientInterface $httpClient,
        #[WithMonologChannel('external_services')]
        private readonly LoggerInterface $logger = new NullLogger()
    ) {}

    public function isPossible(): bool
    {
        return $this->enabled;
    }

    public function isCachable(): bool
    {
        return true;
    }

    public function getLastException(): ?Throwable
    {
        return $this->lastException;
    }

    public function loadForecast(Location $location): ?WeatherData
    {
        $this->lastException = null;
        $timestamp = $location->getTimestamp() ?? time();

        if (! $location->hasPosition() || $timestamp > time()) {
            return null;
        }

        $nearestHour = (int) round($timestamp / 3600) * 3600;

        try {
            $weather = $this->getWeatherDataForHour($nearestHour, $this->requestHourlyData($location, $nearestHour));
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('Open-Meteo API request failed.', [
                'exception' => $exception,
            ]);
            $this->lastException = $exception;

            return null;
        }

        if ($weather->hasNoUsableData()) {
            return null;
        }

        $location->setDateTime(new DateTime()->setTimestamp($nearestHour));

        return $weather;
    }

    /**
     * @return array<string, list<int|float|null>>
     *
     * @throws ExceptionInterface if the request fails or the response is invalid
     */
    private function requestHourlyData(Location $location, int $timestamp): array
    {
        $date = gmdate('Y-m-d', $timestamp);
        $options = [
            'query' => [
                'latitude' => round((float) $location->getLatitude(), self::COORDINATE_PRECISION),
                'longitude' => round((float) $location->getLongitude(), self::COORDINATE_PRECISION),
                'start_date' => $date,
                'end_date' => $date,
                'hourly' => implode(',', self::VARIABLES),
                'timeformat' => 'unixtime',
            ],
        ];

        if ($this->proxy !== null && $this->proxy !== '') {
            $options['proxy'] = $this->proxy;
        }

        return $this->httpClient->request('GET', self::URL, $options)->toArray()['hourly'] ?? [];
    }

    /**
     * @param array<string, list<int|float|null>> $hourly
     */
    private function getWeatherDataForHour(int $timestamp, array $hourly): WeatherData
    {
        $index = array_search($timestamp, $hourly['time'] ?? [], true);
        $values = [];

        foreach (self::VARIABLES as $variable) {
            $value = $index === false ? null : $hourly[$variable][$index] ?? null;
            $values[$variable] = $value === null ? null : (int) round($value);
        }

        $data = new WeatherData();
        $data->Source = WeatherSourceProfile::OPEN_METEO;
        $data->Temperature = $values['temperature_2m'];
        $data->Humidity = $values['relative_humidity_2m'];
        $data->AirPressure = $values['pressure_msl'];
        $data->WindSpeed = $values['wind_speed_10m'];
        $data->WindDirection = $values['wind_direction_10m'] === null ? null : $values['wind_direction_10m'] % 360;
        $data->InternalConditionId = $values['weather_code'] === null
            ? WeatherConditionProfile::UNKNOWN
            : new OpenMeteoMapping()->toInternal($values['weather_code']);

        return $data;
    }
}
