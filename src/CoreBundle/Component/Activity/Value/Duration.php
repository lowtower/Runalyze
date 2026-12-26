<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Value;

final readonly class Duration
{
    private const int SECONDS_PER_DAY = 86400;

    private const string DECIMAL_POINT = ',';

    private float $seconds;

    /**
     * @param float|string|int $input seconds as float or "[[[z\d ]H:]i:]s[(.|,)u]"
     */
    public function __construct(int|float|string $input = 0)
    {
        $this->seconds = is_numeric($input) ? (float) $input : self::parse($input);
    }

    /**
     * @param float|string|int $input seconds as float or "[[[z\d ]H:]i:]s[(.|,)u]"
     */
    public static function format(int|float|string $input): string
    {
        return new self($input)->string();
    }

    private static function parse(string $string): float
    {
        $parts = explode('.', str_replace(',', '.', $string));
        $days = explode('d ', $parts[0]);
        $seconds = isset($parts[1]) ? (float) ('0.' . $parts[1]) : 0.0;

        if (isset($days[1])) {
            $seconds += self::SECONDS_PER_DAY * (float) $days[0];
        }

        foreach (array_reverse(explode(':', $days[1] ?? $days[0])) as $position => $part) {
            $seconds += (float) $part * 60 ** $position;
        }

        return $seconds;
    }

    public function seconds(): float
    {
        return $this->seconds;
    }

    public function isZero(): bool
    {
        return $this->seconds === 0.0;
    }

    /**
     * Shortest format that fits, fractions of a second are only shown below one hour
     */
    public function string(): string
    {
        $seconds = round(abs($this->seconds), 2);
        $wholeSeconds = (int) $seconds;
        $sign = $this->seconds < 0.0 && $seconds > 0.0 ? '-' : '';

        if ($wholeSeconds >= self::SECONDS_PER_DAY) {
            return $sign . intdiv($wholeSeconds, self::SECONDS_PER_DAY) . 'd ' . gmdate('H:i:s', $wholeSeconds);
        }

        if ($wholeSeconds >= 3600) {
            return $sign . gmdate('G:i:s', $wholeSeconds);
        }

        return $sign . intdiv($wholeSeconds, 60) . gmdate(':s', $wholeSeconds)
            . ($seconds > $wholeSeconds ? self::DECIMAL_POINT . self::hundredths($seconds) : '');
    }

    /**
     * Durations below one minute are shown with hundredths, e.g. "8,18s"
     */
    public function competitionString(): string
    {
        $seconds = round($this->seconds, 2);

        if ($seconds >= 60.0 || $seconds <= 0.0) {
            return $this->string();
        }

        return (int) $seconds . self::DECIMAL_POINT . self::hundredths($seconds) . 's';
    }

    /**
     * Hours are always shown and not limited to one day, e.g. "27:13:08"
     */
    public function hourString(): string
    {
        $seconds = (int) round(abs($this->seconds), 2);

        return ($this->seconds < 0.0 && $seconds > 0 ? '-' : '') . intdiv($seconds, 3600) . gmdate(':i:s', $seconds);
    }

    /**
     * Difference as HTML, empty if one of the durations is zero
     *
     * @param bool $invert by default, larger is 'better'; set to true to invert that
     */
    public function compareTo(self $other, bool $invert = false): string
    {
        if ($this->isZero() || $other->isZero()) {
            return '';
        }

        $isPositive = $invert ? $this->seconds <= $other->seconds : $this->seconds > $other->seconds;
        $difference = new self(round(abs($this->seconds - $other->seconds)))->string();

        return $isPositive
            ? '<span class="plus">+' . $difference . '</span>'
            : '<span class="minus">-' . $difference . '</span>';
    }

    private static function hundredths(float $seconds): string
    {
        return sprintf('%02d', (int) round(fmod($seconds, 1.0) * 100));
    }
}
