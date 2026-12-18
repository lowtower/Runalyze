<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Sum;

use DateInterval;
use DateTimeImmutable;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;

final readonly class SumChartRange
{
    /**
     * @param non-empty-list<int> $boundaries
     */
    private function __construct(
        private array $boundaries
    ) {}

    public static function forMonths(string $year, DateTimeImmutable $now): self
    {
        $start = $now->setDate((int) $now->format('Y'), (int) $now->format('m'), 1)->setTime(0, 0);

        if ($year === 'last6months' || $year === 'last12months') {
            $count = $year === 'last6months' ? 6 : 12;
            $end = $start->add(new DateInterval('P1M'));
            $start = $end->sub(new DateInterval('P' . $count . 'M'));
        } else {
            $start = $start->setDate((int) $year, 1, 1);
            $end = $start->add(new DateInterval('P1Y'));
        }

        return self::between($start, $end, new DateInterval('P1M'));
    }

    public static function forWeeks(string $year, DateTimeImmutable $now, WeekStart $weekStart): self
    {
        $offset = $weekStart->isSunday() ? new DateInterval('P1D') : new DateInterval('P0D');
        $anchor = $now->add($offset)->setTime(0, 0);

        if ($year === 'last6months' || $year === 'last12months') {
            $count = $year === 'last6months' ? 26 : 52;
            $end = $anchor->setISODate((int) $anchor->format('o'), (int) $anchor->format('W'))->sub($offset)->add(new DateInterval('P1W'));
            $start = $end->sub(new DateInterval('P' . $count . 'W'));
        } else {
            $start = $anchor->setISODate((int) $year, 1)->sub($offset);
            $end = $anchor->setISODate((int) $year + 1, 1)->sub($offset);
        }

        return self::between($start, $end, new DateInterval('P1W'));
    }

    private static function between(DateTimeImmutable $start, DateTimeImmutable $end, DateInterval $step): self
    {
        $boundaries = [$start->getTimestamp()];

        while ($start < $end) {
            $start = $start->add($step);
            $boundaries[] = $start->getTimestamp();
        }

        return new self($boundaries);
    }

    public function count(): int
    {
        return count($this->boundaries) - 1;
    }

    public function start(): int
    {
        return $this->boundaries[0];
    }

    public function end(): int
    {
        return array_last($this->boundaries);
    }

    /**
     * @return list<int>
     */
    public function starts(): array
    {
        return array_slice($this->boundaries, 0, -1);
    }

    /**
     * @return list<int>
     */
    public function ends(): array
    {
        return array_slice($this->boundaries, 1);
    }
}
