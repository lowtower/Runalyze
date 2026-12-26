<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\WeatherForecast\Strategy;

use DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherCondition;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherSource;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\OpenMeteo;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

#[Group('default')]
final class OpenMeteoTest extends TestCase
{
    private function createLocation(string $time): Location
    {
        $location = new Location();
        $location->setPosition(49.44567, 7.75432);
        $location->setDateTime(new DateTime($time));

        return $location;
    }

    /**
     * @param array<string, list<int|float|null>> $values
     */
    private function createResponse(string $firstHour, array $values): MockResponse
    {
        $start = new DateTime($firstHour)->getTimestamp();

        return new MockResponse((string) json_encode([
            'hourly' => [
                'time' => [$start, $start + 3600, $start + 7200],
            ] + $values,
        ]));
    }

    public function testIsOnlyPossibleWhenEnabled(): void
    {
        $this->assertTrue(new OpenMeteo(true, null, new MockHttpClient())->isPossible());
        $this->assertFalse(new OpenMeteo(false, null, new MockHttpClient())->isPossible());
    }

    public function testReturnsAllValuesOfTheNearestHour(): void
    {
        $location = $this->createLocation('2019-07-25 12:40:00 UTC');
        $client = new MockHttpClient($this->createResponse('2019-07-25 12:00:00 UTC', [
            'temperature_2m' => [35.1, 36.6, 37.2],
            'relative_humidity_2m' => [30, 27, 25],
            'pressure_msl' => [1012.1, 1011.6, 1011.0],
            'wind_speed_10m' => [8.0, 9.4, 11.0],
            'wind_direction_10m' => [90, 360, 100],
            'weather_code' => [1, 0, 3],
        ]));

        $strategy = new OpenMeteo(true, null, $client);
        $weather = $strategy->loadForecast($location);

        $this->assertInstanceOf(WeatherData::class, $weather);
        $this->assertSame(37, $weather->Temperature);
        $this->assertSame(27, $weather->Humidity);
        $this->assertSame(1012, $weather->AirPressure);
        $this->assertSame(9, $weather->WindSpeed);
        $this->assertSame(0, $weather->WindDirection);
        $this->assertSame(WeatherCondition::Sunny->value, $weather->InternalConditionId);
        $this->assertSame(WeatherSource::OpenMeteo->value, $weather->Source);
        $this->assertSame(new DateTime('2019-07-25 13:00:00 UTC')->getTimestamp(), $location->getTimestamp());
        $this->assertTrue($strategy->isCachable());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideActivityTimes(): iterable
    {
        yield 'night in Berlin' => ['2019-07-26 00:30:00 Europe/Berlin', '2019-07-25'];
        yield 'evening in New York' => ['2019-07-25 21:00:00 America/New_York', '2019-07-26'];
        yield 'nearest hour is on the next day' => ['2019-07-25 23:45:00 UTC', '2019-07-26'];
    }

    #[DataProvider('provideActivityTimes')]
    public function testRequestsTheDayInUtcWithRoundedCoordinates(string $time, string $expectedDate): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$options['query'], $options['proxy']];

            return new MockResponse('{}');
        });

        new OpenMeteo(true, 'http://proxy.example:8080', $client)->loadForecast($this->createLocation($time));

        $this->assertCount(1, $requests);
        [$query, $proxy] = $requests[0];
        $this->assertSame([49.45, 7.75], [$query['latitude'], $query['longitude']]);
        $this->assertSame([$expectedDate, $expectedDate], [$query['start_date'], $query['end_date']]);
        $this->assertSame('unixtime', $query['timeformat']);
        $this->assertSame('http://proxy.example:8080', $proxy);
    }

    public function testMissingValuesStayEmpty(): void
    {
        $client = new MockHttpClient($this->createResponse('2019-07-25 12:00:00 UTC', [
            'temperature_2m' => [20.0, 21.0, 22.0],
            'wind_speed_10m' => [null, null, null],
        ]));

        $weather = new OpenMeteo(true, null, $client)->loadForecast($this->createLocation('2019-07-25 12:00:00 UTC'));

        $this->assertSame(20, $weather?->Temperature);
        $this->assertNull($weather->WindSpeed);
        $this->assertNull($weather->WindDirection);
        $this->assertNull($weather->Humidity);
        $this->assertNull($weather->AirPressure);
        $this->assertSame(WeatherCondition::Unknown->value, $weather->InternalConditionId);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideResponsesWithoutUsableData(): iterable
    {
        yield 'hour is missing' => ['{"hourly":{"time":[0],"temperature_2m":[20]}}'];
        yield 'values are not available yet' => ['{"hourly":{"time":[1564056000],"temperature_2m":[null],"weather_code":[null]}}'];
        yield 'no hourly data' => ['{}'];
        yield 'text instead of hourly data' => ['{"hourly":"foo"}'];
        yield 'text instead of times and values' => ['{"hourly":{"time":"foo","temperature_2m":"bar"}}'];
        yield 'text instead of numbers' => ['{"hourly":{"time":[1564056000],"temperature_2m":["warm"],"wind_speed_10m":[[]],"weather_code":[{}]}}'];
        yield 'impossible numbers' => ['{"hourly":{"time":[1564056000],"temperature_2m":[1e300],"relative_humidity_2m":[101],"pressure_msl":[0],"wind_speed_10m":[-1],"wind_direction_10m":[361]}}'];
    }

    #[DataProvider('provideResponsesWithoutUsableData')]
    public function testReturnsNothingWithoutUsableData(string $response): void
    {
        $location = $this->createLocation('2019-07-25 12:10:00 UTC');
        $strategy = new OpenMeteo(true, null, new MockHttpClient(new MockResponse($response)));

        $this->assertNull($strategy->loadForecast($location));
        $this->assertNull($strategy->getLastException());
        $this->assertSame(new DateTime('2019-07-25 12:10:00 UTC')->getTimestamp(), $location->getTimestamp());
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function provideFailures(): iterable
    {
        yield 'rate limit' => [new MockResponse('{"error":true}', [
            'http_code' => 429,
        ])];
        yield 'unreachable' => [new MockResponse('', [
            'error' => 'Connection refused',
        ])];
        yield 'invalid JSON' => [new MockResponse('<html>')];
    }

    #[DataProvider('provideFailures')]
    public function testFailureIsRememberedUntilTheNextRequest(MockResponse $failure): void
    {
        $strategy = new OpenMeteo(true, null, new MockHttpClient([$failure, new MockResponse('{}')]));

        $this->assertNull($strategy->loadForecast($this->createLocation('2019-07-25 12:00:00 UTC')));
        $this->assertInstanceOf(ExceptionInterface::class, $strategy->getLastException());

        $this->assertNull($strategy->loadForecast($this->createLocation('2019-07-25 12:00:00 UTC')));
        $this->assertNull($strategy->getLastException());
    }

    public function testCurrentTimeIsUsedWithoutActivityTime(): void
    {
        $client = new MockHttpClient($this->createResponse('2019-07-25 12:00:00 UTC', [
            'temperature_2m' => [35.1, 36.6, 37.2],
        ]));
        $location = new Location();
        $location->setPosition(49.45, 7.75);

        $weather = new OpenMeteo(true, null, $client, clock: new MockClock('2019-07-25 12:40:00 UTC'))->loadForecast($location);

        $this->assertSame(37, $weather?->Temperature);
    }

    public function testNothingIsRequestedWithoutPositionOrForTheFuture(): void
    {
        $client = new MockHttpClient();
        $strategy = new OpenMeteo(true, null, $client);
        $withoutPosition = new Location();
        $withoutPosition->setLocationName('Kaiserslautern');

        $this->assertNull($strategy->loadForecast($withoutPosition));
        $this->assertNull($strategy->loadForecast($this->createLocation('+1 day')));
        $this->assertSame(0, $client->getRequestsCount());
    }
}
