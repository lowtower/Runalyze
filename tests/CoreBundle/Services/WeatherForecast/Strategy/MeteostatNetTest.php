<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\WeatherForecast\Strategy;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherCondition;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherSource;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\MeteostatNet;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[Group('default')]
final class MeteostatNetTest extends \PHPUnit\Framework\TestCase
{
    private function createLocation(string $time = '2020-10-01 15:30:00 Europe/Berlin'): Location
    {
        $location = new Location();
        $location->setPosition(52.4, 10.7);
        $location->setTimezone('Europe/Berlin');
        $location->setDateTime(new \DateTime($time));

        return $location;
    }

    /**
     * @param array<string, mixed> ...$hours
     */
    private function createResponse(array ...$hours): MockResponse
    {
        return new MockResponse(json_encode([
            'data' => $hours,
        ], JSON_THROW_ON_ERROR));
    }

    public function testIsOnlyPossibleWithApiKey(): void
    {
        $this->assertTrue(new MeteostatNet('api-key', null, new MockHttpClient())->isPossible());
        $this->assertFalse(new MeteostatNet('', null, new MockHttpClient())->isPossible());
    }

    public function testRequestsNothingWithoutPosition(): void
    {
        $client = new MockHttpClient();

        $this->assertNull(new MeteostatNet('api-key', null, $client)->loadForecast(new Location()));
        $this->assertSame(0, $client->getRequestsCount());
    }

    public function testRequestsTheDayOfTheActivity(): void
    {
        $response = $this->createResponse();

        new MeteostatNet('api-key', null, new MockHttpClient($response))->loadForecast($this->createLocation());

        $this->assertSame(
            'https://meteostat.p.rapidapi.com/point/hourly?lat=52.4&lon=10.7&start=2020-10-01&end=2020-10-01&tz=Europe/Berlin',
            $response->getRequestUrl()
        );
    }

    public function testRequestsTheCurrentDayWithoutTimeAndTimezone(): void
    {
        $response = $this->createResponse();
        $location = new Location();
        $location->setPosition(52.4, 10.7);

        new MeteostatNet('api-key', null, new MockHttpClient($response), clock: new MockClock('2026-07-01 12:00:00 UTC'))->loadForecast($location);

        $this->assertSame(
            'https://meteostat.p.rapidapi.com/point/hourly?lat=52.4&lon=10.7&start=2026-07-01&end=2026-07-01',
            $response->getRequestUrl()
        );
    }

    public function testReturnsAllValuesOfTheHourOfTheActivity(): void
    {
        $location = $this->createLocation();
        $strategy = new MeteostatNet('api-key', null, new MockHttpClient($this->createResponse(
            [
                'time' => '2020-10-01 14:00:00',
                'temp' => 14,
            ],
            [
                'time' => '2020-10-01 15:00:00',
                'temp' => 15.6,
                'pres' => 1012.4,
                'rhum' => 81,
                'wspd' => 12.6,
                'wdir' => 270,
                'coco' => 1,
            ],
            [
                'time' => '2020-10-01 16:00:00',
                'temp' => 16,
            ]
        )));

        $weather = $strategy->loadForecast($location);

        $this->assertInstanceOf(WeatherData::class, $weather);
        $this->assertSame(16, $weather->Temperature);
        $this->assertSame(1012, $weather->AirPressure);
        $this->assertSame(81, $weather->Humidity);
        $this->assertSame(13, $weather->WindSpeed);
        $this->assertSame(270, $weather->WindDirection);
        $this->assertSame(WeatherCondition::Sunny->value, $weather->InternalConditionId);
        $this->assertSame(WeatherSource::MeteostatNet->value, $weather->Source);
        $this->assertSame(new \DateTime('2020-10-01 15:00:00 Europe/Berlin')->getTimestamp(), $location->getTimestamp());
        $this->assertTrue($strategy->isCachable());
    }

    public function testReturnsNothingIfAllHoursAreLater(): void
    {
        $response = $this->createResponse([
            'time' => '2020-10-01 16:00:00',
            'temp' => 16,
        ]);

        $this->assertNull(new MeteostatNet('api-key', null, new MockHttpClient($response))->loadForecast($this->createLocation()));
    }

    public function testUnknownWeatherCondition(): void
    {
        $response = $this->createResponse([
            'time' => '2020-10-01 15:00:00',
            'temp' => 15,
            'coco' => 9999,
        ]);

        $weather = new MeteostatNet('api-key', null, new MockHttpClient($response))->loadForecast($this->createLocation());

        $this->assertSame(WeatherCondition::Unknown->value, $weather?->InternalConditionId);
    }

    public function testInvalidTimezoneIsReplacedByTheDefault(): void
    {
        $location = $this->createLocation();
        $location->setTimezone('Europe/Nowhere');
        $response = $this->createResponse([
            'time' => $location->getDateTime()
                ?->setTimezone(new \DateTimeZone(date_default_timezone_get()))
                ->format('Y-m-d H:i:s'),
            'temp' => 15,
        ]);

        $this->assertSame(15, new MeteostatNet('api-key', null, new MockHttpClient($response))->loadForecast($location)?->Temperature);
    }

    public function testProxyIsPassedToHttpClient(): void
    {
        $logger = $this->createStub(LoggerInterface::class);
        $location = new Location();
        $location->setPosition(52.4, 10.7);
        $location->setTimezone('Europe/Berlin');
        $location->setDateTime(new \DateTime('2020-10-01 15:30:00'));

        $requestMethod = null;
        $requestOptions = [];
        $client = new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$requestMethod, &$requestOptions): MockResponse {
                $requestMethod = $method;
                $requestOptions = $options;

                return new MockResponse('{"data":[]}');
            }
        );

        $strategy = new MeteostatNet('api-key', 'http://proxy.example:8080', $client, $logger);
        $strategy->loadForecast($location);

        $this->assertSame('GET', $requestMethod);
        $this->assertSame('http://proxy.example:8080', $requestOptions['proxy']);
        $headers = implode("\n", $requestOptions['headers']);
        $this->assertStringContainsString('x-rapidapi-host: meteostat.p.rapidapi.com', $headers);
        $this->assertStringContainsString('x-rapidapi-key: api-key', $headers);
    }

    public function testHandlesLocationWithoutDateTime(): void
    {
        $client = new MockHttpClient([
            new MockResponse(json_encode([
                'data' => [
                    [
                        'time' => '2026-07-01 14:00:00',
                        'temp' => 12.0,
                    ],
                ],
            ], JSON_THROW_ON_ERROR)),
        ]);

        $logger = $this->createStub(LoggerInterface::class);
        $strategy = new MeteostatNet('test-api-key', null, $client, $logger, new MockClock('2026-07-01 12:00:00 UTC'));

        $location = new Location();
        $location->setPosition(52.4, 10.7);
        $location->setTimezone('Europe/Berlin');

        $result = $strategy->loadForecast($location);

        $this->assertInstanceOf(
            WeatherData::class,
            $result,
            'loadForecast() must return weather data for a Location without an explicitly set DateTime.'
        );
        $this->assertEquals(12, $result->Temperature);
    }

    public function testLooksUpTheHourInTheTimezoneOfTheLocation(): void
    {
        $requestedUrl = '';
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requestedUrl): MockResponse {
            $requestedUrl = $url;

            return new MockResponse((string) json_encode([
                'data' => [
                    [
                        'time' => '2025-07-10 19:00:00',
                        'temp' => 19,
                    ],
                    [
                        'time' => '2025-07-10 20:00:00',
                        'temp' => 20,
                    ],
                    [
                        'time' => '2025-07-10 21:00:00',
                        'temp' => 21,
                    ],
                ],
            ]));
        });
        $location = new Location();
        $location->setPosition(40.7, -74.0);
        $location->setTimezone('America/New_York');
        $location->setDateTime(new \DateTime('2025-07-11 00:30:00 UTC'));

        $weather = new MeteostatNet('test-api-key', null, $client)->loadForecast($location);

        $this->assertStringContainsString('start=2025-07-10&end=2025-07-10', $requestedUrl);
        $this->assertSame(20, $weather?->Temperature);
        $this->assertSame(new \DateTime('2025-07-11 00:00:00 UTC')->getTimestamp(), $location->getTimestamp());
    }

    public function testNetworkFailureIsCaughtAndRecordsException(): void
    {
        $client = new MockHttpClient([
            new MockResponse('', [
                'error' => 'Connection refused',
            ]),
        ]);

        $logger = $this->createStub(LoggerInterface::class);
        $strategy = new MeteostatNet('test-api-key', null, $client, $logger);

        $location = new Location();
        $location->setPosition(52.4, 10.7);
        $location->setTimezone('Europe/Berlin');
        $location->setDateTime(new \DateTime('2020-10-01 15:30:00'));

        $result = $strategy->loadForecast($location);

        $this->assertNull($result);
        $this->assertInstanceOf(
            \Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface::class,
            $strategy->getLastException()
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideResponsesWithoutUsableData(): iterable
    {
        yield 'nothing' => [''];
        yield 'text' => ['"unavailable"'];
        yield 'text instead of hours' => ['{"data":"foo"}'];
        yield 'hours without values' => ['{"data":["foo",null,{"time":["2020-10-01"]},{"time":"2020-10-01 15:00:00"}]}'];
        yield 'unknown time format' => ['{"data":[{"time":"2020-10-01","temp":12}]}'];
        yield 'text instead of numbers' => ['{"data":[{"time":"2020-10-01 15:00:00","temp":"warm","pres":[],"rhum":true,"wspd":{},"wdir":"north","coco":[1]}]}'];
        yield 'impossible numbers' => ['{"data":[{"time":"2020-10-01 15:00:00","temp":-9999,"pres":1e300,"rhum":-1,"wspd":999,"wdir":-1}]}'];
    }

    #[DataProvider('provideResponsesWithoutUsableData')]
    public function testReturnsNothingWithoutUsableData(string $response): void
    {
        $time = new \DateTime('2020-10-01 15:30:00 Europe/Berlin');
        $location = new Location();
        $location->setPosition(52.4, 10.7);
        $location->setTimezone('Europe/Berlin');
        $location->setDateTime($time);

        $this->assertNull(new MeteostatNet('test-api-key', null, new MockHttpClient(new MockResponse($response)))->loadForecast($location));
        $this->assertSame($time->getTimestamp(), $location->getTimestamp());
    }
}
