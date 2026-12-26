<?php

declare(strict_types=1);

namespace App\Tests\Config;

use App\Services\Import\ActivityDataContainerFilter;
use App\Services\Import\FileImporter;
use App\Services\RouteNameEvaluation\RouteNameEval;
use App\Services\WeatherForecast\Strategy\MeteostatNet;
use App\Services\WeatherForecast\Strategy\OpenMeteo;
use App\Services\WeatherForecast\Strategy\OpenWeatherMap;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('requiresKernel')]
final class LogChannelTest extends KernelTestCase
{
    /**
     * @param class-string $service
     */
    #[DataProvider('servicesWithTheirOwnChannel')]
    public function testServiceLogsToItsOwnChannel(string $service, string $channel): void
    {
        $instance = self::getContainer()->get($service);
        $this->assertIsObject($instance);

        $logger = new ReflectionProperty($instance, 'logger')->getValue($instance);

        $this->assertInstanceOf(Logger::class, $logger);
        $this->assertSame($channel, $logger->getName());
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function servicesWithTheirOwnChannel(): iterable
    {
        yield 'file import' => [FileImporter::class, 'activity_uploads'];
        yield 'import filter' => [ActivityDataContainerFilter::class, 'activity_uploads'];
        yield 'route names' => [RouteNameEval::class, 'external_services'];
        yield 'OpenWeatherMap' => [OpenWeatherMap::class, 'external_services'];
        yield 'Meteostat' => [MeteostatNet::class, 'external_services'];
        yield 'Open-Meteo' => [OpenMeteo::class, 'external_services'];
    }
}
