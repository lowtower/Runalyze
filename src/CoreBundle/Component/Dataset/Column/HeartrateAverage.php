<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\HeartRate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class HeartrateAverage extends AbstractDatasetColumn
{
    // Bounds of the bar if the athlete has no resting or maximal heart rate.
    private const int HR_MIN = 40;

    private const int HR_MAX = 220;

    public function fields(): array
    {
        return ['pulse_avg'];
    }

    public function label(): string
    {
        return $this->translator->trans('avg.') . ' ' . $this->translator->trans('Heart rate');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('avg.') . ' ' . $this->translator->trans('HR');
    }

    public function contentFor(DatasetContext $context): string
    {
        if ($context->activity()->hrAvg() > 0) {
            return $context->dataview()
                ->hrAvg()
                ->string();
        }

        return '';
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Average;
    }

    public function cssClass(): string
    {
        return 'small';
    }

    public function defaultCssStyle(): string
    {
        return 'font-style:italic;';
    }

    public function valueDependendCssStyle(DatasetContext $context): ?array
    {
        return self::hrBarCssStyle($context->dataview()->hrAvg());
    }

    /**
     * @return array{class: ?string, style: string}|null
     */
    public static function hrBarCssStyle(?HeartRate $hr, ?string $class = 'bar gray'): ?array
    {
        if (! $hr instanceof HeartRate) {
            return null;
        }

        $hrBpm = $hr->inBPM();
        if ($hrBpm === null || $hrBpm <= 0) {
            return null;
        }

        $hrMin = $hr->getHRrest() ?: self::HR_MIN;
        $hrMax = $hr->getHRmax() ?: self::HR_MAX;
        if ($hrMax <= $hrMin) {
            return null;
        }

        $percentage = round(100 * ($hrBpm - $hrMin) / ($hrMax - $hrMin));

        return [
            'class' => $class,
            'style' => '--perc: ' . $percentage . '%;',
        ];
    }
}
