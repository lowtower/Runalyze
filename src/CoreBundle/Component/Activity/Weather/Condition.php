<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

use Runalyze\Bundle\CoreBundle\Component\Html\IconRenderer;
use Runalyze\Profile\Weather\WeatherConditionProfile;
use Symfony\Contracts\Translation\TranslatorInterface;

class Condition
{
    /**
     * @var int see \Runalyze\Profile\Weather\WeatherConditionProfile
     */
    protected int $identifier;

    /**
     * @return array<array-key, int>
     */
    public static function completeList(): array
    {
        return WeatherConditionProfile::getEnum();
    }

    /**
     * @param int $identifier see \Runalyze\Profile\Weather\WeatherConditionProfile
     */
    public function __construct(
        int $identifier,
        private readonly TranslatorInterface $translator
    ) {
        $this->set($identifier);
    }

    public function set(mixed $identifier): void
    {
        if (! is_numeric($identifier) || ! in_array($identifier, self::completeList())) {
            $this->identifier = WeatherConditionProfile::UNKNOWN;
        } else {
            $this->identifier = (int) $identifier;
        }
    }

    /**
     * @return int see \Runalyze\Profile\Weather\WeatherConditionProfile
     */
    public function id(): int
    {
        return $this->identifier;
    }

    public function isUnknown(): bool
    {
        return $this->identifier === WeatherConditionProfile::UNKNOWN;
    }

    /**
     * @param string $tooltip can contain HTML
     * @see http://forecastfont.iconvau.lt/
     */
    public function icon(bool $isNight = false, string $tooltip = ''): string
    {
        $night = $isNight ? ' weather-night' : '';

        [$base, $layer] = match ($this->identifier) {
            WeatherConditionProfile::SUNNY => [$isNight ? 'weather-moon' : 'weather-sun', ''],
            WeatherConditionProfile::FAIR => ['', 'weather-cloudy weather-sunny' . $night],
            WeatherConditionProfile::CLOUDY => ['weather-cloudy', $night],
            WeatherConditionProfile::FOGGY => ['', 'weather-mist'],
            WeatherConditionProfile::CHANGEABLE => ['weather-basecloud', 'weather-drizzle ' . ($isNight ? 'weather-night' : 'weather-sunny')],
            WeatherConditionProfile::THUNDERSTORM => ['weather-basethundercloud', 'weather-thunder' . $night],
            WeatherConditionProfile::RAINY => ['weather-basecloud', 'weather-drizzle' . $night],
            WeatherConditionProfile::HEAVYRAIN => ['weather-basecloud', 'weather-showers' . $night],
            WeatherConditionProfile::SNOWING => ['weather-basecloud', 'weather-snowy' . $night],
            WeatherConditionProfile::WINDY => ['', 'weather-windy'],
            default => ['', ''],
        };

        return IconRenderer::renderElement(
            trim('weather ' . $base),
            $tooltip,
            $layer === '' ? '' : IconRenderer::renderElement(trim($layer))
        );
    }

    public function string(): string
    {
        return match ($this->identifier) {
            WeatherConditionProfile::SUNNY => $this->translator->trans('sunny'),
            WeatherConditionProfile::FAIR => $this->translator->trans('fair'),
            WeatherConditionProfile::CLOUDY => $this->translator->trans('cloudy'),
            WeatherConditionProfile::CHANGEABLE => $this->translator->trans('changeable'),
            WeatherConditionProfile::RAINY => $this->translator->trans('rainy'),
            WeatherConditionProfile::SNOWING => $this->translator->trans('snowing'),
            WeatherConditionProfile::HEAVYRAIN => $this->translator->trans('heavy rain'),
            WeatherConditionProfile::FOGGY => $this->translator->trans('foggy'),
            WeatherConditionProfile::THUNDERSTORM => $this->translator->trans('thundery'),
            WeatherConditionProfile::WINDY => $this->translator->trans('windy'),
            default => $this->translator->trans('unknown'),
        };
    }
}
