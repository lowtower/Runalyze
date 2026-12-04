<?php

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Ajax;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\Util\LocalTime;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class DataBrowserLinker
{
    private TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null,
        private ?string $athleteUrl = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    /**
     * Get a ajax-link to a specified DataBrowser
     * @param string $name Name to be displayed as link
     * @param int $startTimestampInNoTimezone Timestamp for first date in browser
     * @param int $endTimestampInNoTimezone Timestamp for last date in browser
     * @param int $sportid sport-id to filter one sport
     * @param string $title title for the link
     * @return string HTML-link
     */
    public function link(string $name, $startTimestampInNoTimezone, $endTimestampInNoTimezone, string $title = '', string $rel = '', ?int $sportid = null): string
    {
        $href = ($this->athleteUrl ?? 'call/call.DataBrowser.display.php') . '?start=' . $startTimestampInNoTimezone . '&end=' . $endTimestampInNoTimezone;
        if ($sportid !== null) {
            $href .= '&sport=' . $sportid;
        }

        if ($this->athleteUrl !== null) {
            return Ajax::link($name, 'publicList', $href, '', $title);
        }

        return Ajax::link($name, 'data-browser-inner', $href, $rel, $title, 'Pace.restart()');
    }

    /**
     * Get a ajax-link to a specified DataBrowser
     * @param string $name Name to be displayed as link
     * @param int $time Timestamp of the week
     * @param bool $transformToLocalTime
     * @param int $sportid sport-id to filter one sport
     * @return string HTML-link
     */
    public function weekLink(string $name, $time, $transformToLocalTime = true, ?int $sportid = null): string
    {
        $localTime = $transformToLocalTime ? LocalTime::fromServerTime($time) : new LocalTime($time, $this->translator);

        return $this->link($name, $localTime->weekstart(), $localTime->weekend(), '', 'week-link', $sportid);
    }

    /**
     * Get a ajax-link to a specified DataBrowser
     * @param string $name Name to be displayed as link
     * @param int $timestampInNoTimezone Timestamp of the month
     * @param int $sportid sport-id to filter one sport
     * @return string HTML-link
     */
    public function monthLink(string $name, $timestampInNoTimezone, ?int $sportid = null): string
    {
        $localTime = new LocalTime($timestampInNoTimezone, $this->translator);

        return $this->link($name, $localTime->monthStart(), $localTime->monthEnd(), '', 'month-link', $sportid);
    }

    /**
     * Get a ajax-link to a specified DataBrowser
     * @param string $name Name to be displayed as link
     * @param int $timestampInNoTimezone Timestamp of the year
     * @param int $sportid sport-id to filter one sport
     * @return string HTML-link
     */
    public function yearLink(string $name, $timestampInNoTimezone, ?int $sportid = null): string
    {
        $localTime = new LocalTime($timestampInNoTimezone, $this->translator);

        return $this->link($name, $localTime->yearStart(), $localTime->yearEnd(), '', 'year-link', $sportid);
    }

    /**
     * Get previous timestamps depending on current time-interval (just an alias for getNextTimestamps($start, $end, true);)
     * @param int $startTimestampInNoTimezone Timestamp for first date in browser
     * @param int $endTimestampInNoTimezone Timestamp for last date in browser
     * @return array Returns an array {'start', 'end'}
     */
    public static function prevTimestamps(TranslatorInterface $translator, $startTimestampInNoTimezone, $endTimestampInNoTimezone): array
    {
        return self::nextTimestamps($translator, $startTimestampInNoTimezone, $endTimestampInNoTimezone, true);
    }

    /**
     * Get next timestamps depending on current time-interval
     * @param int $startTimestampInNoTimezone Timestamp for first date in browser
     * @param int $endTimestampInNoTimezone Timestamp for last date in browser
     * @param bool $getPrev optional to get previous timestamps
     * @return array Returns an array {'start', 'end'}
     */
    public static function nextTimestamps(TranslatorInterface $translator, $startTimestampInNoTimezone, $endTimestampInNoTimezone, $getPrev = false): array
    {
        $start = new LocalTime(is_numeric($startTimestampInNoTimezone) ? $startTimestampInNoTimezone : null, $translator);
        $end = new LocalTime(is_numeric($endTimestampInNoTimezone) ? $endTimestampInNoTimezone : null, $translator);

        $date = [];
        $factor = $getPrev ? -1 : 1;
        $diff_in_days = round(($end->getTimestamp() - $start->getTimestamp()) / 86400);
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
