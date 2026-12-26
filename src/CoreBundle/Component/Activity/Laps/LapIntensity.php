<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Laps;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Active laps are the normal case, swimming and edited activities can also have rest laps.
 * The others come from workouts of Garmin devices.
 *
 * Keep the values used by assets/modules/activity-form.mjs in sync with this enum.
 */
enum LapIntensity: string implements TranslatableInterface
{
    /**
     * The value is empty because laps were stored without an intensity in the past.
     */
    case Active = '';
    case Rest = 'R';
    case Warmup = 'W';
    case Cooldown = 'C';
    case Recovery = 'Y';
    case Interval = 'I';
    case Other = 'O';

    /**
     * @param int $value com.garmin.fit.Intensity
     */
    public static function tryFromFit(int $value): ?self
    {
        return match ($value) {
            0 => self::Active,
            1 => self::Rest,
            2 => self::Warmup,
            3 => self::Cooldown,
            4 => self::Recovery,
            5 => self::Interval,
            6 => self::Other,
            default => null,
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::Active => $translator->trans('Active', locale: $locale),
            self::Rest => $translator->trans('Rest', locale: $locale),
            self::Warmup => $translator->trans('Warmup', locale: $locale),
            self::Cooldown => $translator->trans('Cooldown', locale: $locale),
            self::Recovery => $translator->trans('Recovery', locale: $locale),
            self::Interval => $translator->trans('Interval', locale: $locale),
            self::Other => $translator->trans('Other', locale: $locale),
        };
    }
}
