<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Sum;

use DateTimeImmutable;
use Runalyze\Bundle\CoreBundle\Component\Date\CalendarNames;

final class MonthlySumChartData extends SumChartData
{
    protected function createRange(): SumChartRange
    {
        return SumChartRange::forMonths($this->Year, $this->now);
    }

    protected function getCSSid(): string
    {
        return 'monthKM' . $this->Year . '_' . $this->Sport->id();
    }

    protected function getTitle(): string
    {
        return $this->translator->trans('Monthly chart:');
    }

    /**
     * @return list<array{int, string}>
     */
    protected function getXLabels(): array
    {
        $months = [];

        foreach ($this->range->starts() as $index => $start) {
            $months[] = [$index, CalendarNames::shortMonth($this->translator, (int) new DateTimeImmutable('@' . $start)->format('m'))];
        }

        return $months;
    }

    protected function factorForWeekKm(): float
    {
        return 365 / 12 / 7;
    }
}
