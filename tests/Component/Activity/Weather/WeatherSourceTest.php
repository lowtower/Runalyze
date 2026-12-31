<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Weather;

use App\Component\Activity\Weather\WeatherSource;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class WeatherSourceTest extends TestCase
{
    #[DataProvider('sources')]
    public function testAttribution(int $storedValue, string $expected): void
    {
        $this->assertSame($expected, WeatherSource::from($storedValue)->getAttribution(new FakeTranslator()));
    }

    public function testTranslatedCacheLabelIsEscaped(): void
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->expects($this->once())->method('trans')->with('internal database')->willReturn('<database>');

        $this->assertSame('&lt;database&gt;', WeatherSource::DatabaseCache->getAttribution($translator));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function sources(): iterable
    {
        yield 'OpenWeatherMap' => [1, '© <a href="https://openweathermap.org/" target="_blank" rel="noopener noreferrer">OpenWeather</a> (<a href="https://openweathermap.org/guide" target="_blank" rel="noopener noreferrer">ODbL for standard plans</a>)'];
        yield 'database cache' => [2, 'internal database'];
        yield 'Dark Sky' => [3, 'Powered by Dark Sky'];
        yield 'Meteostat' => [4, '<a href="https://meteostat.net/" target="_blank" rel="noopener noreferrer">Meteostat</a> and its <a href="https://meteostat.net/docs/providers" target="_blank" rel="noopener noreferrer">data providers</a> (<a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener noreferrer">CC BY 4.0</a>)'];
        yield 'Open-Meteo' => [5, '<a href="https://open-meteo.com/" target="_blank" rel="noopener noreferrer">Open-Meteo</a> (<a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener noreferrer">CC BY 4.0</a>)'];
    }
}
