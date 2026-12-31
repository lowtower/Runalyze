<?php

declare(strict_types=1);

namespace App\Component\Activity\Value;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Primary benefit of a training, as determined by Garmin devices
 */
enum TrainingBenefit: int implements TranslatableInterface
{
    case Recovery = 1;
    case Base = 2;
    case Tempo = 3;
    case Threshold = 4;
    case VO2max = 5;
    case Anaerobic = 6;
    case Sprint = 7;

    public function color(): string
    {
        return match ($this) {
            self::Recovery, self::Base => 'var(--color-success)',
            self::Tempo, self::Threshold, self::VO2max => 'var(--color-warning)',
            self::Anaerobic, self::Sprint => 'var(--color-primary)',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::Recovery => $translator->trans('Recovery', locale: $locale),
            self::Base => $translator->trans('Base', locale: $locale),
            self::Tempo => $translator->trans('Tempo', locale: $locale),
            self::Threshold => $translator->trans('Threshold', locale: $locale),
            self::VO2max => 'VO2max',
            self::Anaerobic => $translator->trans('Anaerobic', locale: $locale),
            self::Sprint => $translator->trans('Sprint', locale: $locale),
        };
    }
}
