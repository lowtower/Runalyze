<?php

declare(strict_types=1);

/**
 * This file contains class::RPE
 * @package Runalyze\Data
 */

namespace Runalyze\Data;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * RPE - Perceived Exertion Scale
 *
 * @author Michael Pohl
 * @package Runalyze\Data
 */
class RPE
{
    /**
     * @return array<int, string>
     */
    public static function completeList(TranslatorInterface $translator): array
    {
        // #TSC change from old 6-15 Borg to CR10 Borg
        return [
            1 => '1 - ' . $translator->trans('Very light'),
            2 => '2 - ' . $translator->trans('Light'),
            3 => '3 - Moderat',
            4 => '4 - ' . $translator->trans('Somewhat hard'),
            5 => '5 - ' . $translator->trans('Hard'),
            6 => '6 - ' . $translator->trans('Hard'),
            7 => '7 - ' . $translator->trans('Very Hard'),
            8 => '8 - ' . $translator->trans('Very Hard'),
            9 => '9 - ' . $translator->trans('Extremely hard'),
            10 => '10 - ' . $translator->trans('Maximal exertion'),
        ];
    }

    public static function validRPE(int $value): bool
    {
        return $value >= 1 && $value <= 10;
    }

    public static function getString(TranslatorInterface $translator, int $value): ?string
    {
        if (self::validRPE($value)) {
            return self::completeList($translator)[$value];
        }

        return null;
    }
}
