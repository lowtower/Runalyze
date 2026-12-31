<?php

declare(strict_types=1);

namespace App\Component\Chart\Activity;

use App\Component\Activity\Data\HrvSeries;
use App\Component\Chart\Activity\Collector\PoincareCollector;
use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class PoincareChartFactory
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

    public function create(?int $activityId, HrvSeries $hrv): ActivityChart
    {
        $key = 'hrvpoincare';
        $id = $key . '_' . $activityId;
        $pairs = array_map(
            static fn (array $pair): array => [(float) $pair[0], (float) $pair[1]],
            new PoincareCollector($hrv)->pairs()
        );

        if ($pairs === []) {
            return new ActivityChart($key, $id, null);
        }

        return new ActivityChart($key, $id, new ChartDefinition($id, 600, 190, [
            'name' => $this->translator->trans('R-R interval') . ' n',
            'formatter' => [
                'unit' => 'ms',
            ],
        ], [[
            'formatter' => [
                'unit' => 'ms',
            ],
        ]], [[
            'name' => $this->translator->trans('R-R interval') . ' n+1',
            'type' => 'scatter',
            'color' => ChartColor::Blue,
            'symbolSize' => 3,
            'data' => $pairs,
        ]], showLegend: false));
    }
}
