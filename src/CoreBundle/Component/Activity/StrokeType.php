<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Values of com.garmin.fit.SwimStroke and an additional one for rest lanes
 */
enum StrokeType: int
{
    case Freestyle = 0;
    case Back = 1;
    case Breast = 2;
    case Butterfly = 3;
    case Drill = 4;
    case Mixed = 5;
    case Break = 99;

    public function shortName(TranslatorInterface $translator): string
    {
        return match ($this) {
            self::Freestyle => $translator->trans('Freestyle'),
            self::Back => $translator->trans('Back'),
            self::Breast => $translator->trans('Breast'),
            self::Butterfly => $translator->trans('Butterfly'),
            self::Drill => $translator->trans('Drill'),
            self::Mixed => $translator->trans('Mixed'),
            self::Break => $translator->trans('Break'),
        };
    }
}
