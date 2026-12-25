<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Sum;

use DateTimeImmutable;
use Runalyze\Bundle\CoreBundle\Component\Date\CalendarNames;

final class WeeklySumChartData extends SumChartData
{
    protected function yearForTimestamp(int $timestamp): int
    {
        return (int) gmdate('o', $timestamp + ($this->configuration->getGeneral()->getWeekStart()->isSunday() ? 86400 : 0));
    }

    protected function createRange(): SumChartRange
    {
        return SumChartRange::forWeeks($this->Year, $this->now, $this->configuration->getGeneral()->getWeekStart());
    }

    protected function getCSSid(): string
    {
        return 'weekKM' . $this->Year . '_' . $this->Sport->id();
    }

    protected function getTitle(): string
    {
        return $this->translator->trans('Weekly chart:');
    }

    /**
     * @return list<array{int, string}>
     */
    protected function getXLabels(): array
    {
        $weeks = [];

        foreach ($this->range->ends() as $index => $end) {
            $date = new DateTimeImmutable('@' . ($end - 1));
            $label = (int) $date->format('d') <= 7 || $index === 0 ? CalendarNames::shortMonth($this->translator, (int) $date->format('m')) : '';

            if ($label !== '' && $date->format('m') === '01') {
                $label .= " '" . $date->format('y');
            }

            $weeks[] = [$index, $label];
        }

        return $weeks;
    }

    protected function factorForWeekKm(): float
    {
        return 1.0;
    }
}
