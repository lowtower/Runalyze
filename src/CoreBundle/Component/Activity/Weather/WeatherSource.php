<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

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
            self::OpenWeatherMap => '<a href="http://openweathermap.org/" target="_blank">openweathermap.org</a>',
            self::DatabaseCache => $translator->trans('internal database'),
            self::DarkSky => '<a href="https://darksky.net/poweredby/" target="_blank">Powered by Dark Sky</a>',
            self::MeteostatNet => '<a href="https://meteostat.net/" target="_blank">meteostat.net</a>',
            self::OpenMeteo => '<a href="https://open-meteo.com/" target="_blank">open-meteo.com</a>',
        };
    }
}
