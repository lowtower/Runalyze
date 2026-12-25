<?php

declare(strict_types=1);

namespace Runalyze\Tests\Service\WeatherForecast\Strategy;

use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Runalyze\Profile\Weather\WeatherConditionProfile;
use Runalyze\Service\WeatherForecast\Location;
use Runalyze\Service\WeatherForecast\Strategy\MeteostatNet;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class MeteostatNetStrategyTest extends \PHPUnit\Framework\TestCase
{
    protected \ReflectionMethod $GetUrlForMethod;

    protected \ReflectionMethod $GetDataElementOfTimeMethod;

    protected \ReflectionMethod $GetWeatherDataFromResultMethod;

    protected MeteostatNet $Strategy;

    protected function setUp(): void
    {
        $this->Strategy = new MeteostatNet('test-api-key', null, new MockHttpClient(), $this->createStub(LoggerInterface::class));

        $this->GetUrlForMethod = new \ReflectionMethod($this->Strategy, 'getUrlFor');

        $this->GetDataElementOfTimeMethod = new \ReflectionMethod($this->Strategy, 'getDataElementOfTime');

        $this->GetWeatherDataFromResultMethod = new \ReflectionMethod($this->Strategy, 'getWeatherDataFromResult');
    }

    public function testUrlCreation(): void
    {
        $location = new Location();
        $location->setPosition(52.4, 10.7);
        $location->setTimezone('Europe/Berlin');
        $location->setDateTime(new \DateTime('2020-10-01 15:30:00'));

        $url = $this->GetUrlForMethod->invokeArgs($this->Strategy, [$location]);

        $this->assertStringContainsString('lat=52.4', (string) $url);
        $this->assertStringContainsString('lon=10.7', (string) $url);
        $this->assertStringContainsString('start=2020-10-01', (string) $url);
        $this->assertStringContainsString('end=2020-10-01', (string) $url);
        $this->assertStringContainsString('tz=Europe/Berlin', (string) $url);
    }

    public function testSelectsCorrectHour(): void
    {
        $data = [
            [
                'time' => '2020-10-01 10:00:00',
                'temp' => 10,
            ],
            [
                'time' => '2020-10-01 11:00:00',
                'temp' => 11,
            ],
            [
                'time' => '2020-10-01 12:00:00',
                'temp' => 12,
            ],
        ];
        $date = new \DateTime('2020-10-01 11:30:00');
        $result = $this->GetDataElementOfTimeMethod->invokeArgs($this->Strategy, [$date, $data]);

        $this->assertEquals(11, $result['temp']);
    }

    public function testWeatherDataConversion(): void
    {
        $current = [
            'temp' => 15.3,
            'pres' => 1012.4,
            'rhum' => 81,
            'wspd' => 12.3,
            'wdir' => 270,
            'coco' => 1,
        ];
        $weather = $this->GetWeatherDataFromResultMethod->invokeArgs($this->Strategy, [$current]);

        $this->assertEquals(15, $weather->Temperature);
        $this->assertEquals(1012, $weather->AirPressure);
        $this->assertEquals(81, $weather->Humidity);
        $this->assertEquals(12, $weather->WindSpeed);
        $this->assertEquals(270, $weather->WindDirection);
        $this->assertEquals(WeatherConditionProfile::SUNNY, $weather->InternalConditionId);
    }

    public function testUrlCreationWithoutDateTime(): void
    {
        $location = new Location();
        $location->setPosition(52.4, 10.7);
        $location->setTimezone('Europe/Berlin');

        $timezone = new \DateTimeZone('Europe/Berlin');
        $dateBefore = new \DateTime('now', $timezone);

        $url = $this->GetUrlForMethod->invokeArgs($this->Strategy, [$location]);
        $dateAfter = new \DateTime('now', $timezone);

        $this->assertStringContainsString('lat=52.4', (string) $url);
        $this->assertStringContainsString('lon=10.7', (string) $url);
        $this->assertStringContainsString('tz=Europe/Berlin', (string) $url);

        $hasExpectedStartDate = str_contains($url, 'start=' . $dateBefore->format('Y-m-d')) || str_contains($url, 'start=' . $dateAfter->format('Y-m-d'));
        $hasExpectedEndDate = str_contains($url, 'end=' . $dateBefore->format('Y-m-d')) || str_contains($url, 'end=' . $dateAfter->format('Y-m-d'));

        $this->assertTrue($hasExpectedStartDate);
        $this->assertTrue($hasExpectedEndDate);
    }

    public function testNoMatchingTimestampReturnsEmptyArray(): void
    {
        $data = [
            [
                'time' => '2020-10-01 10:00:00',
            ],
            [
                'time' => '2020-10-01 11:00:00',
            ],
        ];

        $result = $this->GetDataElementOfTimeMethod->invokeArgs($this->Strategy, [new \DateTime('2020-10-01 09:00:00'), $data]);

        $this->assertSame([], $result);
    }

    public function testUnknownWeatherCondition(): void
    {
        $weather = $this->GetWeatherDataFromResultMethod->invokeArgs($this->Strategy, [[
            'coco' => 9999,
        ]]);

        $this->assertEquals(WeatherConditionProfile::UNKNOWN, $weather->InternalConditionId);
    }

    public function testTemperatureAndWindSpeedAreRounded(): void
    {
        $current = [
            'temp' => 15.6,
            'wspd' => 12.6,
        ];

        $weather = $this->GetWeatherDataFromResultMethod->invokeArgs($this->Strategy, [$current]);

        $this->assertEquals(16, $weather->Temperature);
        $this->assertEquals(13, $weather->WindSpeed);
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
        $timezone = new \DateTimeZone('Europe/Berlin');
        $nowInLocationTimezone = new \DateTime('now', $timezone);

        $client = new MockHttpClient([
            new MockResponse(json_encode([
                'data' => [
                    [
                        'time' => $nowInLocationTimezone->format('Y-m-d H:i:s'),
                        'temp' => 12.0,
                    ],
                ],
            ], JSON_THROW_ON_ERROR)),
        ]);

        $logger = $this->createStub(LoggerInterface::class);
        $strategy = new MeteostatNet('test-api-key', null, $client, $logger);

        $location = new Location();
        $location->setPosition(52.4, 10.7);
        $location->setTimezone('Europe/Berlin');

        $result = $strategy->loadForecast($location);

        $this->assertInstanceOf(
            \Runalyze\Parser\Activity\Common\Data\WeatherData::class,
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

    public function testUrlUsesTheCurrentDateWhenLocationHasNeitherDateNorTimezone(): void
    {
        $location = new Location();
        $location->setPosition(52.4, 10.7);

        $before = date('Y-m-d');
        $url = $this->GetUrlForMethod->invoke($this->Strategy, $location);

        $this->assertContains($url, array_map(
            static fn (string $date): string => MeteostatNet::URL . '?lat=52.4&lon=10.7&start=' . $date . '&end=' . $date . '&tz=',
            [$before, date('Y-m-d')]
        ));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideResponsesWithoutUsableData(): iterable
    {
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
