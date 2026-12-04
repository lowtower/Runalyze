<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use PlotMonthSumData;
use PlotSumData;
use PlotWeekSumData;
use Symfony\Component\HttpFoundation\InputBag;

final class SumPlotFactory
{
    /**
     * @param InputBag<covariant string|int|float|bool|null> $query
     */
    public function create(int $accountId, InputBag $query, string $navigationUrl): PlotSumData
    {
        if ($query->getString('type') === 'week') {
            return new PlotWeekSumData($accountId, $query, $navigationUrl, 'week');
        }

        return new PlotMonthSumData($accountId, $query, $navigationUrl, 'month');
    }
}
