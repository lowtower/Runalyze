<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose;

use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use App\Component\Date\LocalTime;
use JsonException;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class PrognoseTrendPlotRenderer
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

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
            'chart' => new ChartDefinition($plotId, 800, 450, $this->timeAxis($prognosis, $prognosisWithEndurance, $results), [
                $this->durationAxis($prognosis, $prognosisWithEndurance, $results),
            ], [
                [
                    'name' => $this->translator->trans('Prognosis'),
                    'color' => ChartColor::Orange,
                    'data' => $this->points($prognosis),
                ],
                [
                    'name' => $this->translator->trans('Prognosis with marathon shape'),
                    'color' => ChartColor::Blue,
                    'data' => $this->points($prognosisWithEndurance),
                ],
                [
                    'name' => $this->translator->trans('Result'),
                    'type' => 'scatter',
                    'color' => ChartColor::Text,
                    'data' => $this->points($results),
                    'symbolSize' => 4,
                ],
            ])->templateData(),
        ];
    }

    /**
     * @param array<int, float> ...$series
     * @return array<string, mixed>
     */
    private function timeAxis(array ...$series): array
    {
        $timestamps = [];
        foreach ($series as $values) {
            foreach ($values as $timestamp => $value) {
                if ($value > 0 && is_finite($value)) {
                    $timestamps[] = $timestamp;
                }
            }
        }

        $day = 86400000;
        $span = $timestamps === [] ? 0 : max($timestamps) - min($timestamps);
        $kind = match (true) {
            $span < 60 * $day => 'day-month',
            $span < 365 * $day => 'month-short',
            default => 'month-year',
        };

        return [
            'type' => 'time',
            'axisLine' => true,
            'splitLine' => true,
            'minInterval' => ($span < 60 * $day ? 1 : 28) * $day,
            'formatter' => [
                'kind' => $kind,
                'timeZone' => 'UTC',
            ],
        ];
    }

    /**
     * @param array<int, float> ...$series
     * @return array<string, mixed>
     */
    private function durationAxis(array ...$series): array
    {
        $axis = [
            'axisLine' => true,
            'formatter' => [
                'kind' => 'duration',
            ],
        ];
        $measurements = [];
        foreach ($series as $values) {
            foreach ($values as $value) {
                if ($value > 0 && is_finite($value)) {
                    $measurements[] = $value;
                }
            }
        }

        if ($measurements === []) {
            return $axis;
        }

        $minimum = min($measurements);
        $maximum = max($measurements);
        $target = max(1000, ($maximum - $minimum) / 8);
        $interval = 86400000;
        foreach ([1000, 2000, 5000, 10000, 15000, 30000, 60000, 120000, 300000, 600000, 900000, 1800000, 3600000, 7200000, 14400000, 43200000, 86400000] as $step) {
            if ($step >= $target) {
                $interval = $step;
                break;
            }
        }

        while ($interval < $target) {
            $interval *= 2;
        }

        $lower = floor($minimum / $interval) * $interval;
        $upper = max($lower + $interval, ceil($maximum / $interval) * $interval);

        return [
            ...$axis,
            'min' => $lower,
            'max' => $upper,
            'interval' => $interval,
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
