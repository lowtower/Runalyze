<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\HrvSeries;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\PoincareCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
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
            'color' => '#000000',
            'symbolSize' => 3,
            'data' => $pairs,
        ]], showLegend: false));
    }
}
