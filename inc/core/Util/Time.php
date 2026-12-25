<?php

declare(strict_types=1);

/**
 * This file contains class::Time
 * @package Runalyze\Util
 */

namespace Runalyze\Util;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Class for standard operations for timestamps
 *
 * @author Hannes Christiansen
 * @package Runalyze\Util
 */
class Time
{
    /**
     * Absolute difference in days between two timestamps
     * @param int $time_2 optional
     */
    public static function diffInDays(int $time_1, int $time_2 = 0): float
    {
        if ($time_2 === 0) {
            $time_2 = time();
        }

        return floor(abs(($time_1 - $time_2) / (3600 * 24)));
    }

    /**
     * Get the name of a day
     * @param string $w     date('w');
     * @param bool $short   short version, default: false
     * @codeCoverageIgnore
     */
    public static function weekday(TranslatorInterface $translator, string $w, bool $short = false): string
    {
        return match ((int) $w % 7) {
            0 => $short ? $translator->trans('Sun') : $translator->trans('Sunday'),
            1 => $short ? $translator->trans('Mon') : $translator->trans('Monday'),
            2 => $short ? $translator->trans('Tue') : $translator->trans('Tuesday'),
            3 => $short ? $translator->trans('Wed') : $translator->trans('Wednesday'),
            4 => $short ? $translator->trans('Thu') : $translator->trans('Thursday'),
            5 => $short ? $translator->trans('Fri') : $translator->trans('Friday'),
            default => $short ? $translator->trans('Sat') : $translator->trans('Saturday'),
        };
    }

    /**
     * Get the name of the month
     * @param string $m     date('m');
     * @param bool $short   short version, default: false
     * @codeCoverageIgnore
     */
    public static function month(TranslatorInterface $translator, string $m, bool $short = false): string
    {
        return match ((int) $m % 12) {
            1 => $short ? $translator->trans('Jan') : $translator->trans('January'),
            2 => $short ? $translator->trans('Feb') : $translator->trans('February'),
            3 => $short ? $translator->trans('Mar') : $translator->trans('March'),
            4 => $short ? $translator->trans('Apr') : $translator->trans('April'),
            5 => $short ? $translator->trans('May') : $translator->trans('May'),
            6 => $short ? $translator->trans('Jun') : $translator->trans('June'),
            7 => $short ? $translator->trans('Jul') : $translator->trans('July'),
            8 => $short ? $translator->trans('Aug') : $translator->trans('August'),
            9 => $short ? $translator->trans('Sep') : $translator->trans('September'),
            10 => $short ? $translator->trans('Oct') : $translator->trans('October'),
            11 => $short ? $translator->trans('Nov') : $translator->trans('November'),
            default => $short ? $translator->trans('Dec') : $translator->trans('December'),
        };
    }
}
