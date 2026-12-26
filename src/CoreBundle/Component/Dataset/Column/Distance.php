<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;
use Runalyze\Bundle\CoreBundle\Component\Html\StressColor;

final class Distance extends AbstractDatasetColumn
{
    public const string KEY_DISTANCE_COMPARISON = 'distance_to_compare_to';

    public function fields(): array
    {
        return ['distance'];
    }

    public function label(): string
    {
        return $this->translator->trans('Distance');
    }

    public function contentFor(DatasetContext $context): string
    {
        if ($context->hasData(self::KEY_DISTANCE_COMPARISON)) {
            return $context->dataview()
                ->distance()
                . $this->distanceComparison($context->activity()->distance() ?? 0.0, $context->data(self::KEY_DISTANCE_COMPARISON));
        }

        return $context->dataview()
            ->distance();
    }

    private function distanceComparison(float $currentDistance, float $previousDistance): string
    {
        $Percentage = $this->distanceComparisonPercentage($currentDistance, $previousDistance);
        $String = ($Percentage !== 0) ? sprintf('%+d', $Percentage) . '&nbsp;&#37;' : '-';

        return ' <small style="display:inline-block;width:55px;color:' . StressColor::forValue(100 * $Percentage / 30) . '">' . $String . '</small>';
    }

    private function distanceComparisonPercentage(float $currentDistance, float $previousDistance): int
    {
        if ($previousDistance == 0) {
            return 0;
        }

        return (int) round(100 * ($currentDistance - $previousDistance) / $previousDistance, 1);
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Sum;
    }
}
