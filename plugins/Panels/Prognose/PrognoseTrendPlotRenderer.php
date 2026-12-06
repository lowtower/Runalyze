<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose;

use JsonException;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Util\LocalTime;

final readonly class PrognoseTrendPlotRenderer
{
    /**
     * @param array<int, float> $prognosis
     * @param array<int, float> $prognosisWithEndurance
     * @param list<array{time: int, id: int, official_time: float}> $raceResults
     * @param null|callable(int): bool $isFunCompetition
     * @return array{plot_id: string, chart: array{id: string, width: int, height: int, specification: string}|null}
     *
     * @throws JsonException
     */
    public function render(
        float $distance,
        array $prognosis,
        array $prognosisWithEndurance,
        array $raceResults,
        bool $hasHistory,
        ?callable $isFunCompetition = null
    ): array {
        $plotId = 'formverlauf_' . str_replace('.', '_', (string) $distance);

        if (! $hasHistory) {
            return [
                'plot_id' => $plotId,
                'chart' => null,
            ];
        }

        $results = [];
        foreach ($raceResults as $result) {
            if ($isFunCompetition !== null && $isFunCompetition($result['id'])) {
                continue;
            }

            $results[new LocalTime($result['time'])->toServerTimestamp() * 1000] = $result['official_time'] * 1000;
        }

        return [
            'plot_id' => $plotId,
            'chart' => new ChartDefinition($plotId, 800, 450, [
                'type' => 'time',
                'formatter' => [
                    'kind' => 'date',
                    'timeZone' => 'UTC',
                ],
            ], [[
                'formatter' => [
                    'kind' => 'duration',
                ],
            ]], [
                [
                    'name' => __('Prognosis'),
                    'color' => '#880000',
                    'data' => $this->points($prognosis),
                ],
                [
                    'name' => __('Prognosis with marathon shape'),
                    'color' => '#000088',
                    'data' => $this->points($prognosisWithEndurance),
                ],
                [
                    'name' => __('Result'),
                    'type' => 'scatter',
                    'color' => '#000000',
                    'data' => $this->points($results),
                ],
            ])->templateData(),
        ];
    }

    /**
     * @param array<int, float> $values
     * @return list<array{int, float|null}>
     */
    private function points(array $values): array
    {
        ksort($values, SORT_NUMERIC);
        $points = [];
        foreach ($values as $timestamp => $value) {
            $points[] = [$timestamp, $value == 0.0 ? null : $value];
        }

        return $points;
    }
}
