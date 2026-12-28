<?php

declare(strict_types=1);

namespace App\Services\WeatherForecast\Strategy;

use App\Component\Activity\Weather\WeatherCondition;
use App\Component\Activity\Weather\WeatherData;
use App\Component\Activity\Weather\WeatherSource;
use App\Services\Import\LastExceptionAwareInterface;
use App\Services\PausingHttpClient;
use App\Services\WeatherForecast\Exception\TooOldForCurrentConditionsException;
use App\Services\WeatherForecast\Location;
use App\Services\WeatherForecast\WeatherValues;
use DateTime;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

/**
 * Current weather conditions, so only recent activities are supported.
 *
 * @see https://openweathermap.org/current
 */
#[AutoconfigureTag('runalyze.weather_strategy', [
    'priority' => 100,
])]
class OpenWeatherMap implements StrategyInterface, LastExceptionAwareInterface
{
    private const string URL = 'https://api.openweathermap.org/data/2.5/weather';

    /**
     * @var int [s]
     */
    private const int DEFAULT_MAX_AGE_IN_SECONDS = 7200;

    private ?Throwable $lastException = null;

    public function __construct(
        #[Autowire(param: 'app.openweathermap_api_key')]
        private readonly string $apiKey,
        #[Autowire(param: 'app.weather_proxy')]
        private readonly ?string $proxy,
        #[Autowire(service: PausingHttpClient::class)]
        private readonly HttpClientInterface $httpClient,
        #[WithMonologChannel('external_services')]
        private readonly LoggerInterface $logger = new NullLogger(),
        #[Autowire(param: 'app.weather_max_age_for_current_conditions')]
        private readonly int $maxAgeInSeconds = self::DEFAULT_MAX_AGE_IN_SECONDS,
        private readonly ClockInterface $clock = new NativeClock()
    ) {}

    public function isPossible(): bool
    {
        return $this->apiKey !== '';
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

        try {
            $this->checkAge($location);
            $result = $this->requestCurrentConditions($location);
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('OpenWeatherMap API request failed.', [
                'exception' => $exception,
            ]);
            $this->lastException = $exception;

            return null;
        } catch (RuntimeException $exception) {
            $this->lastException = $exception;

            return null;
        }

        $weather = $this->getWeatherData($result);

        if ($weather->hasNoUsableData()) {
            return null;
        }

        $this->updateLocation($location, $result);

        return $weather;
    }

    /**
     * @throws TooOldForCurrentConditionsException
     */
    private function checkAge(Location $location): void
    {
        $now = $this->clock->now()->getTimestamp();

        if ($location->isOlderThan($this->maxAgeInSeconds, $now)) {
            throw new TooOldForCurrentConditionsException(sprintf(
                'OpenWeatherMap only provides current conditions; activity is %sh old, exceeding the configured %ds threshold.',
                round(($now - (int) $location->getTimestamp()) / 3600, 1),
                $this->maxAgeInSeconds
            ));
        }
    }

    /**
     * @throws ExceptionInterface if the request fails or the response is invalid
     * @throws RuntimeException if the response contains an error
     */
    private function requestCurrentConditions(Location $location): WeatherValues
    {
        $place = $location->hasPosition() ? [
            'lat' => $location->getLatitude(),
            'lon' => $location->getLongitude(),
        ] : [
            'q' => $location->getLocationName(),
        ];

        $result = new WeatherValues($this->httpClient->request('GET', self::URL, [
            'query' => $place + [
                'APPID' => $this->apiKey,
            ],
            'proxy' => $this->proxy ?: null,
        ])->toArray());
        $errorCode = $result->integer('cod', 400, 999);

        if ($errorCode !== null) {
            throw new RuntimeException(sprintf(
                'OpenWeatherMap request failed (cod: %d): %s',
                $errorCode,
                $result->text('message') ?? 'unknown error'
            ));
        }

        return $result;
    }

    private function getWeatherData(WeatherValues $result): WeatherData
    {
        $main = $result->section('main');
        $wind = $result->section('wind');
        $condition = $result->section('weather')
            ->section(0)
            ->integer('id', 0, 999);

        $data = new WeatherData();
        $data->Source = WeatherSource::OpenWeatherMap->value;
        $data->Temperature = $main->temperature('temp', 273.15);
        $data->AirPressure = $main->airPressure('pressure');
        $data->Humidity = $main->humidity('humidity');
        $data->WindSpeed = $wind->windSpeed('speed', 3.6);
        $data->WindDirection = $wind->windDirection('deg');
        $data->InternalConditionId = WeatherCondition::fromOpenWeatherMap($condition)
            ->value;

        return $data;
    }

    private function updateLocation(Location $location, WeatherValues $result): void
    {
        $latitude = $result->section('coord')
            ->number('lat', -90, 90);
        $longitude = $result->section('coord')
            ->number('lon', -180, 180);
        $timestamp = $result->integer('dt', 0, $this->clock->now()->getTimestamp() + 86400);

        if ($latitude !== null && $longitude !== null) {
            $location->setPosition($latitude, $longitude);
        }

        if ($timestamp !== null) {
            $location->setDateTime(new DateTime()->setTimestamp($timestamp));
        }
    }
}
