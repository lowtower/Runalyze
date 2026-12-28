<?php

declare(strict_types=1);

namespace App\Component\Activity\Tool;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum HeartRateZoneSource implements TranslatableInterface
{
    case Activity;
    case Sport;
    case Default;

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::Activity => $translator->trans('activity stored zones', locale: $locale),
            self::Sport => $translator->trans('sport stored zones', locale: $locale),
            self::Default => $translator->trans('default zones', locale: $locale),
        };
    }
}
