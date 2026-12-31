<?php

namespace App\Component\Activity;

use App\Component\Configuration\Parameter\WeekStart;
use App\Component\Date\LocalTime;

final readonly class DataBrowserLinker
{
    public function __construct(
        private ?string $athleteUrl = null,
        private ?WeekStart $weekStart = null
    ) {}

    /**
     * @return array{href: string, target: string, rel: string, restarts_pace: bool} data for templates/dashboard/data_browser/link_attributes.html.twig
     */
    public function range(int $startTimestampInNoTimezone, int $endTimestampInNoTimezone, ?int $sportId = null, string $rel = ''): array
    {
        $isPublic = $this->athleteUrl !== null;

        return [
            'href' => ($this->athleteUrl ?? 'databrowser') . '?' . http_build_query([
                'start' => $startTimestampInNoTimezone,
                'end' => $endTimestampInNoTimezone,
                'sport' => $sportId,
            ]),
            'target' => $isPublic ? 'publicList' : 'data-browser-inner',
            'rel' => $isPublic ? '' : $rel,
            'restarts_pace' => ! $isPublic,
        ];
    }

    /**
     * @return array{href: string, target: string, rel: string, restarts_pace: bool}
     */
    public function week(int $timestampInNoTimezone, ?int $sportId = null): array
    {
        $localTime = new LocalTime($timestampInNoTimezone);

        return $this->range($localTime->startOfWeek($this->weekStart)->getTimestamp(), $localTime->endOfWeek($this->weekStart)->getTimestamp(), $sportId, 'week-link');
    }

    /**
     * @return array{href: string, target: string, rel: string, restarts_pace: bool}
     */
    public function month(int $timestampInNoTimezone, ?int $sportId = null): array
    {
        $localTime = new LocalTime($timestampInNoTimezone);

        return $this->range($localTime->startOfMonth()->getTimestamp(), $localTime->endOfMonth()->getTimestamp(), $sportId, 'month-link');
    }

    /**
     * @return array{href: string, target: string, rel: string, restarts_pace: bool}
     */
    public function year(int $timestampInNoTimezone, ?int $sportId = null): array
    {
        $localTime = new LocalTime($timestampInNoTimezone);

        return $this->range($localTime->startOfYear()->getTimestamp(), $localTime->endOfYear()->getTimestamp(), $sportId, 'year-link');
    }

    /**
     * Address of the calendar
     */
    public function weekUrl(int $timestampInNoTimezone): string
    {
        $localTime = new LocalTime($timestampInNoTimezone);

        return 'calendar?' . http_build_query([
            'start' => $localTime->startOfWeek($this->weekStart)->getTimestamp(),
            'end' => $localTime->endOfWeek($this->weekStart)->getTimestamp(),
        ]);
    }

    /**
     * Link to the page with the calendar.
     *
     * @param string $name can contain HTML
     */
    public function weekLink(string $name, int $timestampInNoTimezone): string
    {
        return '<a href="' . htmlspecialchars($this->weekUrl($timestampInNoTimezone)) . '" rel="week-link">' . $name . '</a>';
    }

    /**
     * Get previous timestamps depending on current time-interval (just an alias for getNextTimestamps($start, $end, true);)
     * @param int $startTimestampInNoTimezone Timestamp for first date in browser
     * @param int $endTimestampInNoTimezone Timestamp for last date in browser
     * @return array{start: int, end: int}
     */
    public static function prevTimestamps($startTimestampInNoTimezone, $endTimestampInNoTimezone): array
    {
        return self::nextTimestamps($startTimestampInNoTimezone, $endTimestampInNoTimezone, true);
    }

    /**
     * Get next timestamps depending on current time-interval
     * @param int $startTimestampInNoTimezone Timestamp for first date in browser
     * @param int $endTimestampInNoTimezone Timestamp for last date in browser
     * @param bool $getPrev optional to get previous timestamps
     * @return array{start: int, end: int}
     */
    public static function nextTimestamps($startTimestampInNoTimezone, $endTimestampInNoTimezone, $getPrev = false): array
    {
        $start = new LocalTime(is_numeric($startTimestampInNoTimezone) ? $startTimestampInNoTimezone : null);
        $end = new LocalTime(is_numeric($endTimestampInNoTimezone) ? $endTimestampInNoTimezone : null);

        $date = [];
        $factor = $getPrev ? -1 : 1;
        $diff_in_days = (int) round(($end->getTimestamp() - $start->getTimestamp()) / 86400);
        $start_month = (int) $start->format('m');
        $start_day = (int) $start->format('d');
        $start_year = (int) $start->format('Y');
        $end_month = (int) $end->format('m');
        $end_day = (int) $end->format('d');
        $end_year = (int) $end->format('Y');

        if ($diff_in_days > 360 && $diff_in_days < 370) {
            $start_year += $factor;
            $end_year += $factor;
        } elseif ($diff_in_days >= 28 && $diff_in_days <= 31) {
            $start_month += $factor;
            $end_month += $factor;

            if ($start_day === 1 && $end_day !== 0) {
                $end_month = $start_month + 1;
                $end_day = 0;
            }
        } else {
            $start_day += $diff_in_days * $factor;
            $end_day += $diff_in_days * $factor;
        }

        $date['start'] = $start->setDate($start_year, $start_month, $start_day)->setTime(0, 0, 0)->getTimestamp();
        $date['end'] = $end->setDate($end_year, $end_month, $end_day)->setTime(23, 59, 59)->getTimestamp();

        return $date;
    }
}
