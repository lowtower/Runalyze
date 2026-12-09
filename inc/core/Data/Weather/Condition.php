<?php

namespace Runalyze\Data\Weather;

use Runalyze\Profile\Weather\WeatherConditionProfile;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Icon\Weather;
use Runalyze\View\Icon\WeatherIcon;
use Symfony\Contracts\Translation\TranslatorInterface;

class Condition
{
    /**
     * @var int see \Runalyze\Profile\Weather\WeatherConditionProfile
     */
    protected int $identifier;

    public static function completeList(): array
    {
        return WeatherConditionProfile::getEnum();
    }

    private readonly TranslatorInterface $translator;

    /**
     * @param int $identifier see \Runalyze\Profile\Weather\WeatherConditionProfile
     */
    public function __construct(
        int $identifier,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->set($identifier);
    }

    /**
     * @param int $identifier see \Runalyze\Profile\Weather\WeatherConditionProfile
     */
    public function set($identifier): void
    {
        if (! in_array($identifier, self::completeList())) {
            $this->identifier = WeatherConditionProfile::UNKNOWN;
        } else {
            $this->identifier = $identifier;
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

    public function icon(): WeatherIcon
    {
        return match ($this->identifier) {
            WeatherConditionProfile::SUNNY => new Weather\Sunny(),
            WeatherConditionProfile::FAIR => new Weather\Fair(),
            WeatherConditionProfile::CLOUDY => new Weather\Cloudy(),
            WeatherConditionProfile::FOGGY => new Weather\Foggy(),
            WeatherConditionProfile::CHANGEABLE => new Weather\Changeable(),
            WeatherConditionProfile::THUNDERSTORM => new Weather\Thunderstorm(),
            WeatherConditionProfile::RAINY => new Weather\Rainy(),
            WeatherConditionProfile::HEAVYRAIN => new Weather\Heavyrain(),
            WeatherConditionProfile::SNOWING => new Weather\Snowing(),
            WeatherConditionProfile::WINDY => new Weather\Windy(),
            default => new Weather\Unknown(),
        };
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
