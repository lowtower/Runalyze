<?php

namespace Runalyze\Service\WeatherForecast\Strategy;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Runalyze\Parser\Activity\Common\Data\WeatherData;
use Runalyze\Profile\Weather\Mapping\OpenWeatherMapMapping;
use Runalyze\Profile\Weather\Source\WeatherSourceProfile;
use Runalyze\Profile\Weather\WeatherConditionProfile;
use Runalyze\Service\WeatherForecast\Exception\TooOldForCurrentConditionsException;
use Runalyze\Service\WeatherForecast\Location;
use Runalyze\Service\WeatherForecast\WeatherValues;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Forecast-strategy for using openweathermap.org
 *
 * This weather forecast strategy uses the api of openweathermap.org
 * To use this api, a location has to be set.
 *
 * @see http://openweathermap.org/weather-conditions
 */
class OpenWeatherMap implements StrategyInterface, LastExceptionAwareInterface
{
    public const string URL = 'https://api.openweathermap.org/data/2.5/weather';

    /**
     * @var int [s]
     */
    public const int DEFAULT_MAX_AGE_IN_SECONDS = 7200;

    protected ?\Throwable $LastException = null;

    protected int $MaxAgeInSeconds;

    public function __construct(
        protected string $ApiKey,
        protected ?string $Proxy,
        protected HttpClientInterface $HttpClient,
        #[WithMonologChannel('external_services')]
        private readonly LoggerInterface $logger = new NullLogger(),
        ?int $maxAgeInSeconds = null,
        private readonly ClockInterface $clock = new NativeClock()
    ) {
        $this->MaxAgeInSeconds = $maxAgeInSeconds ?? self::DEFAULT_MAX_AGE_IN_SECONDS;
    }

    public function isPossible(): bool
    {
        return $this->ApiKey !== '';
    }

    public function isCachable(): bool
    {
        return true;
    }

    public function getLastException(): ?\Throwable
    {
        return $this->LastException;
    }

    public function loadForecast(Location $location): ?WeatherData
    {
        $this->LastException = null;

        $result = $this->tryToLoadForecast($location);

        $weather = $this->getWeatherDataFromResult($result);

        if ($weather->hasNoUsableData()) {
            return null;
        }

        $this->updateLocationFromResult($location, $result);

        return $weather;
    }

    private function getWeatherDataFromResult(WeatherValues $result): WeatherData
    {
        $main = $result->section('main');
        $wind = $result->section('wind');
        $condition = $result->section('weather')
            ->section(0)
            ->integer('id', 0, 999);

        $data = new WeatherData();
        $data->Source = WeatherSourceProfile::OPEN_WEATHER_MAP;
        $data->Temperature = $main->temperature('temp', 273.15);
        $data->AirPressure = $main->airPressure('pressure');
        $data->Humidity = $main->humidity('humidity');
        $data->WindSpeed = $wind->windSpeed('speed', 3.6);
        $data->WindDirection = $wind->windDirection('deg');
        $data->InternalConditionId = $condition === null
            ? WeatherConditionProfile::UNKNOWN
            : new OpenWeatherMapMapping()->toInternal($condition);

        return $data;
    }

    private function tryToLoadForecast(Location $location): WeatherValues
    {
        $now = $this->clock->now()->getTimestamp();

        if (! $location->isOlderThan($this->MaxAgeInSeconds, $now)) {
            try {
                $options = [];

                if (! empty($this->Proxy)) {
                    $options['proxy'] = $this->Proxy;
                }

                $response = $this->HttpClient->request('GET', $this->getUrlFor($location), $options);
                $content = json_decode($response->getContent(), true);
                $result = new WeatherValues($content);

                if (is_array($content) && ! empty($content['list'])) {
                    return $result->section('list')
                        ->section(0);
                }

                $errorCode = $result->integer('cod', 400, 999);

                if ($errorCode === null) {
                    return $result;
                }

                $this->LastException = new \RuntimeException(sprintf(
                    'OpenWeatherMap request failed (cod: %d): %s',
                    $errorCode,
                    $result->text('message') ?? 'unknown error'
                ));
            } catch (ExceptionInterface $e) {
                $this->logger->warning('OpenWeatherMap API request failed.', [
                    'exception' => $e,
                ]);

                $this->LastException = $e;
            }
        } else {
            $ageInSeconds = $location->hasDateTime() ? ($now - $location->getTimestamp()) : null;

            $this->LastException = new TooOldForCurrentConditionsException(sprintf(
                'OpenWeatherMap only provides current conditions; activity is %s old, exceeding the configured %ds threshold.',
                $ageInSeconds !== null ? round($ageInSeconds / 3600, 1) . 'h' : 'unknown age',
                $this->MaxAgeInSeconds
            ));
        }

        return new WeatherValues([]);
    }

    protected function getUrlFor(Location $location): string
    {
        $parameter = [];

        if ($location->hasPosition()) {
            $parameter[] = 'lat=' . $location->getLatitude();
            $parameter[] = 'lon=' . $location->getLongitude();
        } else {
            $parameter[] = 'q=' . $location->getLocationName();
        }

        return sprintf(
            '%s?%s&APPID=%s',
            self::URL,
            implode('&', $parameter),
            $this->ApiKey
        );
    }

    private function updateLocationFromResult(Location $location, WeatherValues $result): void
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
            $location->setDateTime(new \DateTime()->setTimestamp($timestamp));
        }
    }
}
