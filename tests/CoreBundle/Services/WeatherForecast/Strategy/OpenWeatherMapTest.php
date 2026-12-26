<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\WeatherForecast\Strategy;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherCondition;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherSource;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\OpenWeatherMap;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[Group('default')]
final class OpenWeatherMapTest extends \PHPUnit\Framework\TestCase
{
    public function testEmptyResponse(): void
    {
        $openWeatherMap = new OpenWeatherMap('', null, new MockHttpClient([
            new MockResponse(''),
        ]));

        $location = new Location();
        $location->setPosition(49.45, 7.75);
        $location->setDateTime(new \DateTime());

        $result = $openWeatherMap->loadForecast($location);

        $this->assertNull($result);
    }

    public function testSimpleResponse(): void
    {
        $openWeatherMap = new OpenWeatherMap('', null, new MockHttpClient([
            new MockResponse('{
                "coord":{"lon":7.75,"lat":49.45},
                "sys":{"message":0.0221,"country":"DE","sunrise":1401334144,"sunset":1401391431},
                "weather":[{"id":803,"main":"Clouds","description":"broken clouds","icon":"04d"}],
                "base":"cmc stations",
                "main":{"temp":290,"pressure":1013.456,"temp_min":16.11,"temp_max":18.2,"humidity":59.24},
                "wind":{"speed":1.76,"deg":313.5},
                "clouds":{"all":76},
                "dt":1401371226,
                "id":2894003,
                "name":"Kaiserslautern",
                "cod":200
            }'),
        ]));

        $location = new Location();
        $location->setPosition(49.45, 7.75);
        $location->setDateTime(new \DateTime());

        $result = $openWeatherMap->loadForecast($location);

        $this->assertInstanceOf(WeatherData::class, $result);

        $this->assertSame(WeatherCondition::Cloudy->value, $result->InternalConditionId);
        $this->assertEqualsWithDelta(6.34, $result->WindSpeed, 0.01);
        $this->assertSame(314, $result->WindDirection);
        $this->assertSame(59, $result->Humidity);
        $this->assertEquals(1013, $result->AirPressure);
        $this->assertEqualsWithDelta(17.0, $result->Temperature, 0.1);
        $this->assertSame(WeatherSource::OpenWeatherMap->value, $result->Source);
    }

    public function testWindDirectionOf360(): void
    {
        $openWeatherMap = new OpenWeatherMap('', null, new MockHttpClient([
            new MockResponse('{
                "wind":{"speed":1.76,"deg":359.9}
            }'),
        ]));

        $location = new Location();
        $location->setPosition(49.45, 7.75);
        $location->setDateTime(new \DateTime());

        $result = $openWeatherMap->loadForecast($location);

        $this->assertInstanceOf(WeatherData::class, $result);

        $this->assertSame(0, $result->WindDirection);
    }

    public function testTooOldActivityReturnsNullNotEmptyWeatherData(): void
    {
        $openWeatherMap = new OpenWeatherMap('some-api-key', null, new MockHttpClient([]));

        $location = new Location();
        $location->setPosition(49.45, 7.75);
        // one full day old - well past both the previous hardcoded 7200s
        // (2h) threshold and any reasonable configured value.
        $location->setDateTime(new \DateTime()->modify('-1 day'));

        $result = $openWeatherMap->loadForecast($location);

        $this->assertNull(
            $result,
            'loadForecast() must return null (not a WeatherData object with '
            . 'all-null fields) when the activity is too old for this '
            . 'strategy to even attempt a request - otherwise '
            . 'WeatherData::isEmpty() incorrectly reports success with no '
            . 'usable data instead of a proper failure.'
        );
    }

    public function testConfigurableMaxAgeAllowsOlderActivityToBeAttempted(): void
    {
        $oneDayInSeconds = 86400;

        $openWeatherMap = new OpenWeatherMap('some-api-key', null, new MockHttpClient([
            new MockResponse('{
                "weather":[{"id":800,"main":"Clear","description":"clear sky","icon":"01d"}],
                "main":{"temp":290,"pressure":1013,"humidity":50},
                "wind":{"speed":2.0,"deg":90},
                "cod":200
            }'),
        ]), maxAgeInSeconds: $oneDayInSeconds);

        $location = new Location();
        $location->setPosition(49.45, 7.75);
        // 5 hours old: would have been rejected by the previous hardcoded
        // 7200s (2h) default, but is well within a 24h configured threshold.
        $location->setDateTime(new \DateTime()->modify('-5 hours'));

        $result = $openWeatherMap->loadForecast($location);

        $this->assertInstanceOf(WeatherData::class, $result);
        $this->assertSame(WeatherCondition::Sunny->value, $result->InternalConditionId);
    }

    public function testAgeOfTheActivityIsDeterminedWithTheClock(): void
    {
        $client = new MockHttpClient(new MockResponse('{"main":{"temp":290},"cod":200}'));
        $openWeatherMap = new OpenWeatherMap('some-api-key', null, $client, maxAgeInSeconds: 7200, clock: new MockClock('2026-07-01 12:00:00 UTC'));

        $location = new Location();
        $location->setPosition(49.45, 7.75);
        $location->setDateTime(new \DateTime('2026-07-01 09:30:00 UTC'));

        $this->assertNull($openWeatherMap->loadForecast($location));
        $this->assertStringContainsString('activity is 2.5h old', (string) $openWeatherMap->getLastException()?->getMessage());

        $location->setDateTime(new \DateTime('2026-07-01 10:00:00 UTC'));

        $this->assertInstanceOf(WeatherData::class, $openWeatherMap->loadForecast($location));
        $this->assertSame(1, $client->getRequestsCount());
    }

    public function testInvalidApiKeyResponseReturnsNullAndRecordsException(): void
    {
        $openWeatherMap = new OpenWeatherMap('invalid-key', null, new MockHttpClient([
            new MockResponse('{"cod":401,"message":"Invalid API key. Please see https://openweathermap.org/faq#error401 for more info."}'),
        ]));

        $location = new Location();
        $location->setPosition(49.45, 7.75);
        $location->setDateTime(new \DateTime());

        $result = $openWeatherMap->loadForecast($location);

        $this->assertNull($result);
        $this->assertInstanceOf(\Throwable::class, $openWeatherMap->getLastException());
        $this->assertStringContainsString('401', $openWeatherMap->getLastException()->getMessage());
    }

    public function testHttpErrorReturnsNullAndRecordsException(): void
    {
        $openWeatherMap = new OpenWeatherMap('invalid-key', null, new MockHttpClient([
            new MockResponse('Unauthorized', [
                'http_code' => 401,
            ]),
        ]));

        $location = new Location();
        $location->setPosition(49.45, 7.75);
        $location->setDateTime(new \DateTime());

        $this->assertNull($openWeatherMap->loadForecast($location));
        $this->assertInstanceOf(\Throwable::class, $openWeatherMap->getLastException());
        $this->assertStringContainsString('401', $openWeatherMap->getLastException()->getMessage());
    }

    public function testTransportErrorReturnsNullAndRecordsException(): void
    {
        $openWeatherMap = new OpenWeatherMap('some-api-key', null, new MockHttpClient([
            new MockResponse('', [
                'error' => 'Connection failed',
            ]),
        ]));

        $location = new Location();
        $location->setPosition(49.45, 7.75);
        $location->setDateTime(new \DateTime());

        $this->assertNull($openWeatherMap->loadForecast($location));
        $this->assertInstanceOf(\Throwable::class, $openWeatherMap->getLastException());
        $this->assertStringContainsString('Connection failed', $openWeatherMap->getLastException()->getMessage());
    }

    public function testProxyIsPassedAsHttpClientOption(): void
    {
        $httpClient = new MockHttpClient(
            static function (string $method, string $url, array $options): MockResponse {
                self::assertSame('GET', $method);
                self::assertSame('http://proxy.example:8080', $options['proxy']);

                return new MockResponse('{"cod":200}');
            }
        );
        $openWeatherMap = new OpenWeatherMap('some-api-key', 'http://proxy.example:8080', $httpClient);

        $location = new Location();
        $location->setPosition(49.45, 7.75);
        $location->setDateTime(new \DateTime());

        $openWeatherMap->loadForecast($location);
    }

    public function testCredentialsAndCoordinatesAreSentEncrypted(): void
    {
        $response = new MockResponse('{"cod":200}');
        $location = new Location();
        $location->setPosition(49.45, 7.75);
        $location->setDateTime(new \DateTime());

        new OpenWeatherMap('some-api-key', null, new MockHttpClient($response))->loadForecast($location);

        $this->assertSame('https://api.openweathermap.org/data/2.5/weather?lat=49.45&lon=7.75&APPID=some-api-key', $response->getRequestUrl());
    }

    public function testLocationNameCannotAddParametersToTheRequest(): void
    {
        $response = new MockResponse('{"cod":200}');
        $location = new Location();
        $location->setLocationName('Bad Dürkheim&units=metric#');

        new OpenWeatherMap('some-api-key', null, new MockHttpClient($response))->loadForecast($location);

        parse_str((string) parse_url($response->getRequestUrl(), PHP_URL_QUERY), $query);
        $this->assertSame([
            'q' => 'Bad Dürkheim&units=metric#',
            'APPID' => 'some-api-key',
        ], $query);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideResponsesWithoutUsableData(): iterable
    {
        yield 'unknown content' => ['{"foo":"bar"}'];
        yield 'text' => ['"unavailable"'];
        yield 'empty list' => ['{"list":[]}'];
        yield 'list with text' => ['{"list":["foo"]}'];
        yield 'list with keys' => ['{"list":{"foo":"bar"}}'];
        yield 'text instead of sections' => ['{"main":"foo","wind":"bar","weather":"baz","coord":"qux"}'];
        yield 'text instead of numbers' => ['{"main":{"temp":"warm","pressure":[1],"humidity":true},"wind":{"speed":"fast","deg":{}},"weather":[{"id":[]}]}'];
        yield 'impossible numbers' => ['{"main":{"temp":9999,"pressure":-1,"humidity":500},"wind":{"speed":1e300,"deg":1e300}}'];
        yield 'error without text' => ['{"cod":"404","message":["not found"]}'];
    }

    #[DataProvider('provideResponsesWithoutUsableData')]
    public function testReturnsNothingWithoutUsableData(string $response): void
    {
        $location = new Location();
        $location->setPosition(49.45, 7.75);
        $location->setDateTime(new \DateTime());

        $this->assertNull(new OpenWeatherMap('', null, new MockHttpClient(new MockResponse($response)))->loadForecast($location));
        $this->assertSame([49.45, 7.75], [$location->getLatitude(), $location->getLongitude()]);
    }

    public function testInvalidPositionAndTimeOfTheResponseAreIgnored(): void
    {
        $time = new \DateTime();
        $location = new Location();
        $location->setPosition(49.45, 7.75);
        $location->setDateTime($time);
        $response = '{"main":{"temp":"290","humidity":101},"coord":{"lat":"north","lon":500},"dt":1e30}';

        $weather = new OpenWeatherMap('', null, new MockHttpClient(new MockResponse($response)))->loadForecast($location);

        $this->assertSame(17, $weather?->Temperature);
        $this->assertNull($weather->Humidity);
        $this->assertSame([49.45, 7.75], [$location->getLatitude(), $location->getLongitude()]);
        $this->assertSame($time->getTimestamp(), $location->getTimestamp());
    }
}
