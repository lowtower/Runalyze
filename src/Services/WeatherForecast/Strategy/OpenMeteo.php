<?php

declare(strict_types=1);

namespace App\Services\WeatherForecast\Strategy;

use App\Component\Activity\Weather\WeatherCondition;
use App\Component\Activity\Weather\WeatherData;
use App\Component\Activity\Weather\WeatherSource;
use App\Services\Import\LastExceptionAwareInterface;
use App\Services\PausingHttpClient;
use App\Services\WeatherForecast\Location;
use App\Services\WeatherForecast\WeatherValues;
use DateTime;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

/**
 * Hourly historical weather since 1940, calculated by weather models.
 *
 * @see https://open-meteo.com/en/docs/historical-weather-api
 */
#[AutoconfigureTag('runalyze.weather_strategy', [
    'priority' => -100,
])]
class OpenMeteo implements StrategyInterface, LastExceptionAwareInterface
{
    private const string URL = 'https://archive-api.open-meteo.com/v1/archive';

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

    private const int HOURS_PER_DAY = 24;

    private ?Throwable $lastException = null;

    public function __construct(
        #[Autowire(param: 'app.open_meteo_enabled')]
        private readonly bool $enabled,
        #[Autowire(param: 'app.weather_proxy')]
        private readonly ?string $proxy,
        #[Autowire(service: PausingHttpClient::class)]
        private readonly HttpClientInterface $httpClient,
        #[WithMonologChannel('external_services')]
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly ClockInterface $clock = new NativeClock()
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
        $now = $this->clock->now()->getTimestamp();
        $timestamp = $location->getTimestamp() ?? $now;

        if (! $location->hasPosition() || $timestamp > $now) {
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
     * @throws ExceptionInterface if the request fails or the response is invalid
     */
    private function requestHourlyData(Location $location, int $timestamp): WeatherValues
    {
        $date = gmdate('Y-m-d', $timestamp);

        return new WeatherValues($this->httpClient->request('GET', self::URL, [
            'query' => [
                'latitude' => round((float) $location->getLatitude(), self::COORDINATE_PRECISION),
                'longitude' => round((float) $location->getLongitude(), self::COORDINATE_PRECISION),
                'start_date' => $date,
                'end_date' => $date,
                'hourly' => implode(',', self::VARIABLES),
                'timeformat' => 'unixtime',
            ],
            'proxy' => $this->proxy ?: null,
        ])->toArray())->section('hourly');
    }

    private function getWeatherDataForHour(int $timestamp, WeatherValues $hourly): WeatherData
    {
        $values = [];

        for ($index = 0; $index < self::HOURS_PER_DAY; ++$index) {
            if ($hourly->section('time')->integer($index, 0, $timestamp) === $timestamp) {
                foreach (self::VARIABLES as $variable) {
                    $values[$variable] = $hourly->section($variable)
                        ->number($index, -PHP_INT_MAX, PHP_INT_MAX);
                }

                break;
            }
        }

        $weather = new WeatherValues($values);
        $windSpeed = $weather->windSpeed('wind_speed_10m');
        $condition = $weather->integer('weather_code', 0, 99);

        $data = new WeatherData();
        $data->Source = WeatherSource::OpenMeteo->value;
        $data->Temperature = $weather->temperature('temperature_2m');
        $data->Humidity = $weather->humidity('relative_humidity_2m');
        $data->AirPressure = $weather->airPressure('pressure_msl');
        $data->WindSpeed = $windSpeed === null ? null : (int) round($windSpeed);
        $data->WindDirection = $weather->windDirection('wind_direction_10m');
        $data->InternalConditionId = WeatherCondition::fromOpenMeteo($condition)
            ->value;

        return $data;
    }
}
