<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

use Runalyze\Bundle\CoreBundle\Component\Html\IconRenderer;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum WeatherCondition: int implements TranslatableInterface
{
    case Unknown = 1;
    case Sunny = 2;
    case Fair = 3;
    case Cloudy = 4;
    case Changeable = 5;
    case Rainy = 6;
    case Snowing = 7;
    case HeavyRain = 8;
    case Foggy = 9;
    case Thunderstorm = 10;
    case Windy = 11;

    public static function fromId(?int $id): self
    {
        return self::tryFrom((int) $id) ?? self::Unknown;
    }

    /**
     * @see https://openweathermap.org/weather-conditions
     */
    public static function fromOpenWeatherMap(?int $code): self
    {
        return match ($code) {
            800 => self::Sunny,
            801 => self::Fair,
            803, 804 => self::Cloudy,
            300, 301, 701, 711, 721, 731, 741, 802 => self::Changeable,
            201, 202, 302, 310, 311, 312, 321, 500, 501, 511, 520 => self::Rainy,
            502, 503, 504, 521, 522, 531 => self::HeavyRain,
            600, 601, 602, 611, 621 => self::Snowing,
            200, 210, 211, 212, 221, 230, 231, 232 => self::Thunderstorm,
            default => self::Unknown,
        };
    }

    /**
     * @see https://dev.meteostat.net/formats.html#weather-condition-codes
     */
    public static function fromMeteostat(?int $code): self
    {
        return match ($code) {
            1 => self::Sunny,
            2 => self::Fair,
            3 => self::Cloudy,
            4 => self::Changeable, // overcast
            5, 6 => self::Foggy,
            7, 8, 10, 17, 19 => self::Rainy, // including freezing rain and sleet showers
            9, 11, 18 => self::HeavyRain,
            12, 13, 14, 15, 16, 20, 21, 22, 24 => self::Snowing, // including sleet and hail
            23, 25, 26 => self::Thunderstorm,
            27 => self::Windy,
            default => self::Unknown,
        };
    }

    /**
     * @param ?int $code WMO weather interpretation code
     *
     * @see https://open-meteo.com/en/docs#weather_variable_documentation
     */
    public static function fromOpenMeteo(?int $code): self
    {
        return match ($code) {
            0 => self::Sunny,
            1 => self::Fair,
            2 => self::Changeable,
            3 => self::Cloudy,
            45, 48 => self::Foggy,
            51, 53, 55, 56, 57, 61, 63, 66, 80, 81 => self::Rainy,
            65, 67, 82 => self::HeavyRain,
            71, 73, 75, 77, 85, 86 => self::Snowing,
            95, 96, 99 => self::Thunderstorm,
            default => self::Unknown,
        };
    }

    public static function fromEnglishText(string $text): self
    {
        return match (strtolower($text)) {
            'mostly sunny', 'sunny', 'clear' => self::Sunny,
            'partly sunny', 'partly cloudy' => self::Fair,
            'overcast', 'mostly cloudy', 'cloudy' => self::Cloudy,
            'fog' => self::Foggy,
            'mist', 'chance of rain', 'drizzle' => self::Changeable,
            'rain', 'light rain', 'rain and snow', 'freezing drizzle', 'sleet' => self::Rainy,
            'scattered showers', 'showers' => self::HeavyRain,
            'storm', 'windy' => self::Windy,
            'chance of tstorm', 'scattered thunderstorms', 'thunderstorm' => self::Thunderstorm,
            'haze', 'flurries', 'icy', 'snow', 'light snow', 'chance of snow', 'scattered snow showers' => self::Snowing,
            default => self::Unknown,
        };
    }

    /**
     * @param string $tooltip can contain HTML
     * @see http://forecastfont.iconvau.lt/
     */
    public function icon(bool $isNight = false, string $tooltip = ''): string
    {
        $night = $isNight ? ' weather-night' : '';

        [$base, $layer] = match ($this) {
            self::Unknown => ['', ''],
            self::Sunny => [$isNight ? 'weather-moon' : 'weather-sun', ''],
            self::Fair => ['', 'weather-cloudy weather-sunny' . $night],
            self::Cloudy => ['weather-cloudy', $night],
            self::Changeable => ['weather-basecloud', 'weather-drizzle ' . ($isNight ? 'weather-night' : 'weather-sunny')],
            self::Rainy => ['weather-basecloud', 'weather-drizzle' . $night],
            self::Snowing => ['weather-basecloud', 'weather-snowy' . $night],
            self::HeavyRain => ['weather-basecloud', 'weather-showers' . $night],
            self::Foggy => ['', 'weather-mist'],
            self::Thunderstorm => ['weather-basethundercloud', 'weather-thunder' . $night],
            self::Windy => ['', 'weather-windy'],
        };

        return IconRenderer::renderElement(
            trim('weather ' . $base),
            $tooltip,
            $layer === '' ? '' : IconRenderer::renderElement(trim($layer))
        );
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::Unknown => $translator->trans('unknown', locale: $locale),
            self::Sunny => $translator->trans('sunny', locale: $locale),
            self::Fair => $translator->trans('fair', locale: $locale),
            self::Cloudy => $translator->trans('cloudy', locale: $locale),
            self::Changeable => $translator->trans('changeable', locale: $locale),
            self::Rainy => $translator->trans('rainy', locale: $locale),
            self::Snowing => $translator->trans('snowing', locale: $locale),
            self::HeavyRain => $translator->trans('heavy rain', locale: $locale),
            self::Foggy => $translator->trans('foggy', locale: $locale),
            self::Thunderstorm => $translator->trans('thundery', locale: $locale),
            self::Windy => $translator->trans('windy', locale: $locale),
        };
    }
}
