<?php

declare(strict_types=1);

/**
 * This file contains class::PlotMonthSumData
 * @package Runalyze\Plot
 */

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\Util\LocalTime;
use Runalyze\Util\Time;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot month data
 * @package Runalyze\Plot
 */
class PlotMonthSumData extends PlotSumData
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        InputBag $query,
        string $navigationUrl,
        string $type,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($query, $navigationUrl, $type, $translator);
    }

    protected function initTimer(): void
    {
        $this->timerStart = $this->Year === parent::LAST_6_MONTHS ? 7 : 1;
        $this->timerEnd = 12;
    }

    protected function getCSSid(): string
    {
        return 'monthKM' . $this->Year . '_' . $this->Sport->id();
    }

    protected function getTitle(): string
    {
        return $this->translator->trans('Monthly chart:');
    }

    protected function getXLabels(): array
    {
        $months = [];
        $add = ($this->Year === parent::LAST_6_MONTHS || $this->Year === parent::LAST_12_MONTHS) ? date('m') : 0;
        $i = 0;

        for ($m = $this->timerStart; $m <= $this->timerEnd; $m++) {
            $months[] = [$i, Time::month($this->translator, (string) ($m + $add), true)];
            $i++;
        }

        return $months;
    }

    /**
     * Timer table for query
     */
    protected function timer(): string
    {
        if ($this->Year === parent::LAST_6_MONTHS) {
            return '((MONTH(FROM_UNIXTIME(`time`)) + 12 - ' . date('m') . ' - 1)%12 + 1)';
        }

        if ($this->Year === parent::LAST_12_MONTHS) {
            return '((MONTH(FROM_UNIXTIME(`time`)) + 12 - ' . date('m') . ' - 1)%12 + 1)';
        }

        return 'MONTH(FROM_UNIXTIME(`time`))';
    }

    protected function beginningOfLast6Months(): int
    {
        return LocalTime::fromString('first day of -5 months 00:00')->getTimestamp();
    }

    protected function beginningOfLast12Months(): int
    {
        return LocalTime::fromString('first day of -11 months 00:00')->getTimestamp();
    }

    protected function factorForWeekKm(): float
    {
        return 365 / 12 / 7;
    }
}
