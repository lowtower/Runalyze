<?php

declare(strict_types=1);

namespace App\Tests\Services\WeatherForecast\Strategy;

use App\Component\Activity\Weather\WeatherData;
use App\Services\WeatherForecast\DatabaseCacheInterface;
use App\Services\WeatherForecast\Location;
use App\Services\WeatherForecast\Strategy\DatabaseCache;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;

#[Group('default')]
final class DatabaseCacheTest extends \PHPUnit\Framework\TestCase
{
    protected function getStubForResponse(?WeatherData $data = null): DatabaseCacheInterface&Stub
    {
        $stub = $this->createStub(DatabaseCacheInterface::class);
        $stub->method('getCachedWeatherDataFor')
            ->willReturn($data);

        return $stub;
    }

    public function testEmptyResponse(): void
    {
        $cache = new DatabaseCache($this->getStubForResponse());

        $this->assertNull($cache->loadForecast(new Location()));
    }

    public function testSimpleResponse(): void
    {
        $data = new WeatherData();
        $data->Temperature = 17;
        $data->WindDirection = 314;
        $data->WindSpeed = 42;

        $cache = new DatabaseCache($this->getStubForResponse($data));

        $this->assertEquals($data, $cache->loadForecast(new Location()));
    }
}
