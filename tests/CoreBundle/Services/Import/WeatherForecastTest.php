<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;
use Runalyze\Bundle\CoreBundle\Services\Import\WeatherForecast;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\DatabaseCacheInterface;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\DatabaseCache;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\MeteostatNet;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\OpenWeatherMap;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\StrategyInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[Group('default')]
final class WeatherForecastTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return DatabaseCacheInterface&\PHPUnit\Framework\MockObject\MockObject
     */
    protected function getDatabaseCacheMock(): \PHPUnit\Framework\MockObject\MockObject
    {
        /** @var DatabaseCacheInterface&\PHPUnit\Framework\MockObject\MockObject $mock */
        $mock = $this->createMock(DatabaseCacheInterface::class);
        $mock->method('getCachedWeatherDataFor')
            ->willReturn(null);

        return $mock;
    }

    protected function buildWeatherForecast(
        DatabaseCacheInterface $databaseCache,
        OpenWeatherMap $openWeatherMap
    ): WeatherForecast {
        return new WeatherForecast(
            [
                new DatabaseCache($databaseCache),
                $openWeatherMap,
                new MeteostatNet('', null, new MockHttpClient()),
            ],
            $databaseCache
        );
    }

    public function testResultWithoutUsableMeasurementsIsIgnored(): void
    {
        $openWeatherMap = new OpenWeatherMap('dummy-api-key', null, new MockHttpClient([
            new MockResponse('{"cod":200}'),
        ]));

        $databaseCache = $this->getDatabaseCacheMock();
        $databaseCache->expects($this->never())
            ->method('cacheWeatherData');

        $weatherForecast = $this->buildWeatherForecast($databaseCache, $openWeatherMap);

        $location = new Location();
        $location->setPosition(52.2655, 10.5518);
        $location->setDateTime(new \DateTime());

        $this->assertNull($weatherForecast->loadForecast($location));
    }

    public function testNextProviderIsAskedIfTheResponseHasNoUsableMeasurements(): void
    {
        $databaseCache = $this->createStub(DatabaseCacheInterface::class);
        $location = new Location();
        $location->setPosition(52.2655, 10.5518);
        $location->setDateTime(new \DateTime());
        $response = json_encode([
            'data' => [[
                'time' => new \DateTime('today')->format('Y-m-d H:i:s'),
                'temp' => 12,
            ]],
        ], JSON_THROW_ON_ERROR);

        $weather = new WeatherForecast([
            new OpenWeatherMap('api-key', null, new MockHttpClient(new MockResponse('{"cod":200}'))),
            new MeteostatNet('api-key', null, new MockHttpClient(new MockResponse($response))),
        ], $databaseCache)->loadForecast($location);

        $this->assertSame(12, $weather?->Temperature);
    }

    public function testResultWithRealMeasurementsIsStillCached(): void
    {
        $openWeatherMap = new OpenWeatherMap('dummy-api-key', null, new MockHttpClient([
            new MockResponse('{
                "weather":[{"id":800,"main":"Clear","description":"clear sky","icon":"01d"}],
                "main":{"temp":290,"pressure":1013,"humidity":50},
                "wind":{"speed":2.0,"deg":90},
                "cod":200
            }'),
        ]));

        $databaseCache = $this->getDatabaseCacheMock();
        $databaseCache->expects($this->once())
            ->method('cacheWeatherData')
            ->with(
                $this->callback(fn ($data): bool => ! $data->hasNoUsableData()),
                $this->isInstanceOf(Location::class)
            );

        $weatherForecast = $this->buildWeatherForecast($databaseCache, $openWeatherMap);

        $location = new Location();
        $location->setPosition(52.2655, 10.5518);
        $location->setDateTime(new \DateTime());

        $result = $weatherForecast->loadForecast($location);

        $this->assertInstanceOf(WeatherData::class, $result);
        $this->assertFalse($result->hasNoUsableData());
    }

    public function testDiagnosticsBelongToTheLastAttempt(): void
    {
        $strategy = $this->createStub(StrategyInterface::class);
        $strategy->method('isPossible')
            ->willReturn(true);
        $strategy->method('loadForecast')
            ->willReturn(null, new WeatherData());
        $weatherForecast = new WeatherForecast([$strategy], $this->createStub(DatabaseCacheInterface::class));

        $this->assertNull($weatherForecast->loadForecast(new Location()));
        $this->assertSame([
            $strategy::class => 'no_data',
        ], $weatherForecast->getLastAttemptReasons());

        $this->assertInstanceOf(WeatherData::class, $weatherForecast->loadForecast(new Location()));
        $this->assertSame([], $weatherForecast->getLastAttemptReasons());
        $this->assertSame([], $weatherForecast->getLastAttemptExceptions());
    }

    public function testNoResultAtAllIsNeverCached(): void
    {
        $openWeatherMap = new OpenWeatherMap('dummy-api-key', null, new MockHttpClient([
            new MockResponse(''),
        ]));

        $databaseCache = $this->getDatabaseCacheMock();
        $databaseCache->expects($this->never())
            ->method('cacheWeatherData');

        $weatherForecast = $this->buildWeatherForecast($databaseCache, $openWeatherMap);

        $location = new Location();
        $location->setPosition(52.2655, 10.5518);
        $location->setDateTime(new \DateTime());

        $result = $weatherForecast->loadForecast($location);

        $this->assertNull($result);
    }
}
