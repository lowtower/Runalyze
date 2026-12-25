<?php

namespace Runalyze\Service\WeatherForecast\Strategy;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Runalyze\Parser\Activity\Common\Data\WeatherData;
use Runalyze\Profile\Weather\Mapping\MeteostatNetMapping;
use Runalyze\Profile\Weather\Source\WeatherSourceProfile;
use Runalyze\Profile\Weather\WeatherConditionProfile;
use Runalyze\Service\WeatherForecast\Location;
use Runalyze\Service\WeatherForecast\WeatherValues;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Weather-strategy for using meteostat.net.
 * meteostat.net is a free cost service for get historical weather data and is now hosted via rapidapi.com.
 * It loads for the GPS lat/lon the hourly (historical) weather-data and fetch the timed data in the mid of the activity.
 * #TSC
 *
 * @see https://meteostat.net / https://dev.meteostat.net/api/point/hourly.html#endpoint
 */
class MeteostatNet implements StrategyInterface, LastExceptionAwareInterface
{
    public const string URL = 'https://meteostat.p.rapidapi.com/point/hourly';

    protected ?\Throwable $LastException = null;

    public function __construct(
        protected string $ApiKey,
        protected ?string $Proxy,
        protected HttpClientInterface $HttpClient,
        #[WithMonologChannel('external_services')]
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly ClockInterface $clock = new NativeClock()
    ) {}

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

        if (! $location->hasPosition()) {
            return null;
        }

        $result = $this->tryToLoadForecast($location);

        $weather = $this->getWeatherDataFromResult($result);

        if ($weather->hasNoUsableData()) {
            return null;
        }

        $this->updateLocationFromResult($location, $result);

        return $weather;
    }

    /**
     * @param array<string, mixed> $currently
     */
    protected function getWeatherDataFromResult(array $currently): WeatherData
    {
        $values = new WeatherValues($currently);
        $windSpeed = $values->windSpeed('wspd');
        $condition = $values->integer('coco', 0, 99);

        $data = new WeatherData();
        $data->Source = WeatherSourceProfile::METEOSTAT_NET;
        $data->Temperature = $values->temperature('temp');
        $data->AirPressure = $values->airPressure('pres');
        $data->Humidity = $values->humidity('rhum');
        $data->WindSpeed = $windSpeed === null ? null : (int) round($windSpeed);
        $data->WindDirection = $values->windDirection('wdir');
        $data->InternalConditionId = $condition === null
            ? WeatherConditionProfile::UNKNOWN
            : new MeteostatNetMapping()->toInternal($condition);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    protected function tryToLoadForecast(Location $location): array
    {
        $url = $this->getUrlFor($location);
        $this->logger->debug(sprintf('url >> %s.', $url));

        try {
            $headers = [
                'headers' => [
                    'x-rapidapi-host' => 'meteostat.p.rapidapi.com',
                    'x-rapidapi-key' => $this->ApiKey,
                ],
            ];
            if (! empty($this->Proxy)) {
                $headers['proxy'] = $this->Proxy;
            }

            $response = $this->HttpClient->request('GET', $url, $headers);
            $statusCode = $response->getStatusCode();

            $repCont = $response->getContent();
            $this->logger->info(sprintf('status-code >> %d result-raw >> %s', $statusCode, $repCont));

            $result = json_decode($repCont, true);

            // we've get a json with 'meta' and 'data'; 'data' contains one object for every hour
            if (is_array($result) && is_array($result['data'] ?? null)) {
                return $this->getDataElementOfTime($this->getReferenceDateTime($location), $result['data']);
            }
        } catch (ExceptionInterface $requestException) {
            $this->logger->error('MeteostatNet API request failed.', [
                'exception' => $requestException,
            ]);

            $this->LastException = $requestException;

            return [];
        }

        return [];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, mixed>
     */
    protected function getDataElementOfTime(\DateTime $time, array $data): array
    {
        // get activity-time in string-format
        $ymdhms = $time->format('Y-m-d H:i:s');
        $this->logger->debug(sprintf('searching data elements with date %s', $ymdhms));

        // the array is sorted from 00:00 to 23:00; do the reverse and select the right
        foreach (array_reverse($data) as $value) {
            if (! is_array($value)) {
                continue;
            }

            $time = new WeatherValues($value)->text('time');

            if ($time !== null && $ymdhms >= $time && \DateTime::createFromFormat('Y-m-d H:i:s', $time) !== false) {
                $this->logger->debug(sprintf('found data elements for time %s >%s<', $ymdhms, print_r($value, true)));
                return $value;
            }
        }

        return [];
    }

    /**
     * The API expects and returns times in the timezone of the location.
     */
    protected function getReferenceDateTime(Location $location): \DateTime
    {
        $dateTime = $location->getDateTime();

        if ($dateTime instanceof \DateTime && $location->getTimezone() === null) {
            return $dateTime;
        }

        return new \DateTime('@' . ($dateTime?->getTimestamp() ?? $this->clock->now()->getTimestamp()))->setTimezone($this->getTimezoneFor($location));
    }

    private function getTimezoneFor(Location $location): \DateTimeZone
    {
        try {
            return new \DateTimeZone($location->getTimezone() ?? date_default_timezone_get());
        } catch (\Exception) {
            return new \DateTimeZone(date_default_timezone_get());
        }
    }

    protected function getUrlFor(Location $location): string
    {
        $parameter = [
            'lat=' . $location->getLatitude(),
            'lon=' . $location->getLongitude(),
        ];

        $dateTime = $this->getReferenceDateTime($location);

        $ymd = $dateTime->format('Y-m-d');
        $parameter[] = 'start=' . $ymd;
        $parameter[] = 'end=' . $ymd;
        $parameter[] = 'tz=' . $location->getTimezone();

        return sprintf(
            '%s?%s',
            self::URL,
            implode('&', $parameter)
        );
    }

    /**
     * @param array<string, mixed> $result
     */
    protected function updateLocationFromResult(Location $location, array $result): void
    {
        if (isset($result['time'])) {
            $date = \DateTime::createFromFormat('Y-m-d H:i:s', $result['time'], $this->getTimezoneFor($location));

            $location->setDateTime($date ?: null);
        }
    }
}
