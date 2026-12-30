<?php

declare(strict_types=1);

namespace App\Component\Activity\Weather;

use Symfony\Contracts\Translation\TranslatorInterface;

enum WeatherSource: int
{
    case OpenWeatherMap = 1;
    case DatabaseCache = 2;
    case DarkSky = 3;
    case MeteostatNet = 4;
    case OpenMeteo = 5;

    /**
     * @return string can contain HTML
     */
    public function getAttribution(TranslatorInterface $translator): string
    {
        return match ($this) {
            self::OpenWeatherMap => '© <a href="https://openweathermap.org/" target="_blank" rel="noopener noreferrer">OpenWeather</a> (<a href="https://openweathermap.org/guide" target="_blank" rel="noopener noreferrer">ODbL for standard plans</a>)',
            self::DatabaseCache => htmlspecialchars($translator->trans('internal database'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            self::DarkSky => 'Powered by Dark Sky',
            self::MeteostatNet => '<a href="https://meteostat.net/" target="_blank" rel="noopener noreferrer">Meteostat</a> and its <a href="https://meteostat.net/docs/providers" target="_blank" rel="noopener noreferrer">data providers</a> (<a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener noreferrer">CC BY 4.0</a>)',
            self::OpenMeteo => '<a href="https://open-meteo.com/" target="_blank" rel="noopener noreferrer">Open-Meteo</a> (<a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener noreferrer">CC BY 4.0</a>)',
        };
    }
}
