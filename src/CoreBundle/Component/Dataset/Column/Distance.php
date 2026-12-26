<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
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

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        if ($context->hasData(self::KEY_DISTANCE_COMPARISON)) {
            return $this->withComparison($context->dataview()->distance(), $context->activity()->distance() ?? 0.0, $context->data(self::KEY_DISTANCE_COMPARISON));
        }

        return $context->dataview()
            ->distance();
    }

    private function withComparison(string $distance, float $currentDistance, float $previousDistance): CellTemplate
    {
        $Percentage = $this->distanceComparisonPercentage($currentDistance, $previousDistance);

        return new CellTemplate('dataset/column/distance_comparison.html.twig', [
            'distance' => $distance,
            'difference' => $Percentage !== 0 ? sprintf('%+d', $Percentage) . "\u{A0}%" : '-',
            'color' => StressColor::forValue(100 * $Percentage / 30),
        ]);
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
