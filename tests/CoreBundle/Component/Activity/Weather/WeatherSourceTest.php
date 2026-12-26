<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherSource;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class WeatherSourceTest extends TestCase
{
    #[DataProvider('sources')]
    public function testAttribution(int $storedValue, string $expected): void
    {
        $this->assertSame($expected, WeatherSource::from($storedValue)->getAttribution(new FakeTranslator()));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function sources(): iterable
    {
        yield 'OpenWeatherMap' => [1, '<a href="http://openweathermap.org/" target="_blank">openweathermap.org</a>'];
        yield 'database cache' => [2, 'internal database'];
        yield 'Dark Sky' => [3, '<a href="https://darksky.net/poweredby/" target="_blank">Powered by Dark Sky</a>'];
        yield 'Meteostat' => [4, '<a href="https://meteostat.net/" target="_blank">meteostat.net</a>'];
        yield 'Open-Meteo' => [5, '<a href="https://open-meteo.com/" target="_blank">open-meteo.com</a>'];
    }
}
