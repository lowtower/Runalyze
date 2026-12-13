<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Rechenspiele;

use DateTimeZone;
use Throwable;

/**
 * Adapts account-scoped shape plot data to the shared chart renderer.
 */
final readonly class RechenspieleShapePlotOutputAdapter
{
    public function __construct(
        private RechenspieleShapePlotRenderer $renderer
    ) {}

    /**
     * @param array{
     *     atl: array<int, float>,
     *     ctl: array<int, float>,
     *     tsb: array<int, float>,
     *     trimp: array<int, float>,
     *     vo2max: array<int, float>,
     *     vo2max_day: array<int, float>,
     *     marathon_shape: array<int, int>,
     *     max_atl: int,
     *     max_ctl: int,
     *     max_trimp: float,
     *     show_in_percent: bool,
     *     calculate_maxima: bool,
     *     limited_year: ?int,
     *     mark_future: bool,
     *     today_timestamp: int,
     *     last_timestamp: string
     * }|null $plotData
     * @return array{plot_id: string, chart: array{id: string, width: int, height: int, specification: string}|null}
     *
     * @throws Throwable if the plot renderer fails
     */
    public function render(string $range, string $model, ?array $plotData, DateTimeZone $timezone): array
    {
        if ($plotData === null) {
            return $this->renderer->render(
                $range,
                $model,
                [],
                [],
                [],
                [],
                [],
                [],
                [],
                false,
                0.0,
                false,
                $timezone
            );
        }

        return $this->renderer->render(
            $range,
            $model,
            $plotData['atl'],
            $plotData['ctl'],
            $plotData['tsb'],
            $plotData['trimp'],
            $plotData['vo2max'],
            $plotData['vo2max_day'],
            $plotData['marathon_shape'],
            $plotData['show_in_percent'],
            $plotData['max_trimp'],
            true,
            $timezone,
            $plotData['limited_year'],
            $plotData['mark_future'] ? $plotData['today_timestamp'] : null,
            $plotData['mark_future'] ? intdiv((int) $plotData['last_timestamp'], 1000) : null
        );
    }
}
