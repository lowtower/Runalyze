<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Display of the activities of an activity type in the calendar
 */
enum CalendarView: int implements TranslatableInterface
{
    case CompleteRow = 0;
    case OnlyIcon = 1;
    case InheritFromSport = 2;

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::CompleteRow => $translator->trans('complete row', locale: $locale),
            self::OnlyIcon => $translator->trans('only icon', locale: $locale),
            self::InheritFromSport => $translator->trans('Inherit from sport', locale: $locale),
        };
    }
}
