<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

use Runalyze\Profile\Weather\WeatherConditionProfile;
use Runalyze\View\Icon\Weather;
use Runalyze\View\Icon\WeatherIcon;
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
