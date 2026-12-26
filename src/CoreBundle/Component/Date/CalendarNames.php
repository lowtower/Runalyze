<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Date;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The names are written out so that they can be extracted for the translation files.
 */
final class CalendarNames
{
    /**
     * @param int $weekday format "w" or "N" of date()
     */
    public static function weekday(TranslatorInterface $translator, int $weekday): string
    {
        return match ($weekday % 7) {
            0 => $translator->trans('Sunday'),
            1 => $translator->trans('Monday'),
            2 => $translator->trans('Tuesday'),
            3 => $translator->trans('Wednesday'),
            4 => $translator->trans('Thursday'),
            5 => $translator->trans('Friday'),
            default => $translator->trans('Saturday'),
        };
    }

    /**
     * @param int $weekday format "w" or "N" of date()
     */
    public static function shortWeekday(TranslatorInterface $translator, int $weekday): string
    {
        return match ($weekday % 7) {
            0 => $translator->trans('Sun'),
            1 => $translator->trans('Mon'),
            2 => $translator->trans('Tue'),
            3 => $translator->trans('Wed'),
            4 => $translator->trans('Thu'),
            5 => $translator->trans('Fri'),
            default => $translator->trans('Sat'),
        };
    }

    public static function month(TranslatorInterface $translator, int $month): string
    {
        return match ($month % 12) {
            1 => $translator->trans('January'),
            2 => $translator->trans('February'),
            3 => $translator->trans('March'),
            4 => $translator->trans('April'),
            5 => $translator->trans('May'),
            6 => $translator->trans('June'),
            7 => $translator->trans('July'),
            8 => $translator->trans('August'),
            9 => $translator->trans('September'),
            10 => $translator->trans('October'),
            11 => $translator->trans('November'),
            default => $translator->trans('December'),
        };
    }

    public static function shortMonth(TranslatorInterface $translator, int $month): string
    {
        return match ($month % 12) {
            1 => $translator->trans('Jan'),
            2 => $translator->trans('Feb'),
            3 => $translator->trans('Mar'),
            4 => $translator->trans('Apr'),
            5 => $translator->trans('May'),
            6 => $translator->trans('Jun'),
            7 => $translator->trans('Jul'),
            8 => $translator->trans('Aug'),
            9 => $translator->trans('Sep'),
            10 => $translator->trans('Oct'),
            11 => $translator->trans('Nov'),
            default => $translator->trans('Dec'),
        };
    }
}
