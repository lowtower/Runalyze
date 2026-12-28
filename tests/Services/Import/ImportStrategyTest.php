<?php

declare(strict_types=1);

namespace App\Tests\Services\Import;

use App\Component\Activity\Weather\WeatherData;
use App\Repository\WeathercacheRepository;
use App\Services\ElevationCorrection\Strategy\Geonames;
use App\Services\ElevationCorrection\Strategy\TerrainTiles;
use App\Services\Import\ElevationCorrection;
use App\Services\Import\WeatherForecast;
use App\Services\WeatherForecast\Location;
use App\Services\WeatherForecast\Strategy\DatabaseCache;
use App\Services\WeatherForecast\Strategy\MeteostatNet;
use App\Services\WeatherForecast\Strategy\OpenMeteo;
use App\Services\WeatherForecast\Strategy\OpenWeatherMap;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('requiresKernel')]
final class ImportStrategyTest extends KernelTestCase
{
    public function testWeatherChecksCacheBeforeExternalProvidersAndClearsDiagnostics(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $cached = new WeatherData();
        $cached->Temperature = 15;
        $repository = $this->createMock(WeathercacheRepository::class);
        $repository->expects($this->exactly(2))->method('getCachedWeatherDataFor')->willReturn($cached, null);
        $repository->expects($this->never())->method('cacheWeatherData');
        $container->set(WeathercacheRepository::class, $repository);

        $forecast = $container->get(WeatherForecast::class);
        $this->assertInstanceOf(WeatherForecast::class, $forecast);
        $this->assertSame($cached, $forecast->loadForecast(new Location()));
        $this->assertSame([], $forecast->getLastAttemptReasons());

        // External providers are not configured in the test container.
        $this->assertNull($forecast->loadForecast(new Location()));
        $this->assertSame([
            DatabaseCache::class => 'no_data',
            OpenWeatherMap::class => 'not_possible',
            MeteostatNet::class => 'not_possible',
            OpenMeteo::class => 'not_possible',
        ], $forecast->getLastAttemptReasons());

        $forecast->reset();
        $this->assertSame([], $forecast->getLastAttemptReasons());
    }

    public function testElevationFallbackOrderAndExplicitSelectionAreIndependent(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $local = $this->createStub(TerrainTiles::class);
        $local->method('isPossible')->willReturn(true);
        $local->method('loadAltitudeData')->willReturn(null);
        $container->set(TerrainTiles::class, $local);
        $geonames = $this->createMock(Geonames::class);
        $geonames->method('isPossible')->willReturn(true);
        $geonames->expects($this->exactly(2))->method('loadAltitudeData')->willReturn([70], null);
        $geonames->method('getLastException')->willReturn(new RuntimeException());
        $container->set(Geonames::class, $geonames);

        $correction = $container->get(ElevationCorrection::class);
        $this->assertInstanceOf(ElevationCorrection::class, $correction);
        $this->assertSame([70], $correction->loadAltitudeData([49.0], [8.0]));
        $this->assertSame($geonames, $correction->getLastSuccessfulStrategy());
        $this->assertSame([
            $local::class => 'no_data',
        ], $correction->getLastAttemptReasons());

        $this->assertNull($correction->loadAltitudeData([49.0], [8.0]));
        $this->assertNull($correction->getLastSuccessfulStrategy());
        $this->assertSame([
            $local::class => 'no_data',
            $geonames::class => 'no_data',
        ], $correction->getLastAttemptReasons());
        $this->assertSame([
            $geonames::class => RuntimeException::class,
        ], $correction->getLastAttemptExceptions());

        $manual = $this->createStub(TerrainTiles::class);
        $manual->method('loadAltitudeData')->willReturn([42]);
        $this->assertSame([42], $correction->loadAltitudeData([49.0], [8.0], $manual));
        $this->assertSame($manual, $correction->getLastSuccessfulStrategy());
        $this->assertSame([], $correction->getLastAttemptReasons());
        $this->assertSame([], $correction->getLastAttemptExceptions());

        $this->assertNull($correction->loadAltitudeData([49.0], [8.0], $local));
        $this->assertNull($correction->getLastSuccessfulStrategy());
        $this->assertSame([42], $correction->loadAltitudeData([49.0], [8.0], $manual));
        $correction->reset();
        $this->assertNull($correction->getLastSuccessfulStrategy());
    }
}
