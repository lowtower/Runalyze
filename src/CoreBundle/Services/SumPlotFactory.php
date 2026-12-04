<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use PlotMonthSumData;
use PlotSumData;
use PlotWeekSumData;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SumPlotFactory
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

    public function create(InputBag $query, string $navigationUrl): PlotSumData
    {
        if ($query->getString('type') === 'week') {
            return new PlotWeekSumData($query, $navigationUrl, 'week', $this->translator);
        }

        return new PlotMonthSumData($query, $navigationUrl, 'month', $this->translator);
    }
}
