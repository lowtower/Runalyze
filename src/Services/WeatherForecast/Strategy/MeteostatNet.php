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
use DateTimeZone;
use Exception;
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
 * Hourly historical weather of weather stations, hosted by rapidapi.com.
 *
 * @see https://dev.meteostat.net/api/point/hourly.html#endpoint
 */
#[AutoconfigureTag('runalyze.weather_strategy', [
    'priority' => 0,
])]
class MeteostatNet implements StrategyInterface, LastExceptionAwareInterface
{
    private const string HOST = 'meteostat.p.rapidapi.com';

    private const string URL = 'https://' . self::HOST . '/point/hourly';

    private const string TIME_FORMAT = 'Y-m-d H:i:s';

    private ?Throwable $lastException = null;

    public function __construct(
        #[Autowire(param: 'app.meteostatnet_api_key')]
        private readonly string $apiKey,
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

        if (! $location->hasPosition()) {
            return null;
        }

        $time = $this->getLocalTime($location);

        try {
            $hour = $this->findHour($time, $this->requestHours($location, $time));
        } catch (ExceptionInterface $exception) {
            $this->logger->error('MeteostatNet API request failed.', [
                'exception' => $exception,
            ]);
            $this->lastException = $exception;

            return null;
        }

        $weather = $this->getWeatherData($hour);

        if ($weather->hasNoUsableData()) {
            return null;
        }

        $location->setDateTime(
            DateTime::createFromFormat(self::TIME_FORMAT, (string) $hour->text('time'), $this->getTimezone($location)) ?: null
        );

        return $weather;
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws ExceptionInterface if the request fails or the response is invalid
     */
    private function requestHours(Location $location, DateTime $time): array
    {
        $date = $time->format('Y-m-d');
        $hours = $this->httpClient->request('GET', self::URL, [
            'headers' => [
                'x-rapidapi-host' => self::HOST,
                'x-rapidapi-key' => $this->apiKey,
            ],
            'query' => [
                'lat' => $location->getLatitude(),
                'lon' => $location->getLongitude(),
                'start' => $date,
                'end' => $date,
                'tz' => $location->getTimezone(),
            ],
            'proxy' => $this->proxy ?: null,
        ])->toArray()['data'] ?? null;

        return is_array($hours) ? $hours : [];
    }

    /**
     * @param array<array-key, mixed> $hours sorted by time
     */
    private function findHour(DateTime $time, array $hours): WeatherValues
    {
        $latestTime = $time->format(self::TIME_FORMAT);

        foreach (array_reverse($hours) as $hour) {
            $values = new WeatherValues($hour);
            $startTime = $values->text('time');

            if ($startTime !== null && $startTime <= $latestTime && DateTime::createFromFormat(self::TIME_FORMAT, $startTime) !== false) {
                return $values;
            }
        }

        return new WeatherValues([]);
    }

    private function getWeatherData(WeatherValues $hour): WeatherData
    {
        $windSpeed = $hour->windSpeed('wspd');
        $condition = $hour->integer('coco', 0, 99);

        $data = new WeatherData();
        $data->Source = WeatherSource::MeteostatNet->value;
        $data->Temperature = $hour->temperature('temp');
        $data->AirPressure = $hour->airPressure('pres');
        $data->Humidity = $hour->humidity('rhum');
        $data->WindSpeed = $windSpeed === null ? null : (int) round($windSpeed);
        $data->WindDirection = $hour->windDirection('wdir');
        $data->InternalConditionId = WeatherCondition::fromMeteostat($condition)
            ->value;

        return $data;
    }

    /**
     * The API expects and returns times in the timezone of the location.
     */
    private function getLocalTime(Location $location): DateTime
    {
        $dateTime = $location->getDateTime();

        if ($dateTime instanceof DateTime && $location->getTimezone() === null) {
            return $dateTime;
        }

        return new DateTime()
            ->setTimestamp($location->getTimestamp() ?? $this->clock->now()->getTimestamp())
            ->setTimezone($this->getTimezone($location));
    }

    private function getTimezone(Location $location): DateTimeZone
    {
        try {
            return new DateTimeZone($location->getTimezone() ?? date_default_timezone_get());
        } catch (Exception) {
            return new DateTimeZone(date_default_timezone_get());
        }
    }
}
