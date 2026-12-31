<?php

declare(strict_types=1);

namespace App\Component\Chart;

use InvalidArgumentException;
use JsonException;

final readonly class ChartDefinition
{
    /**
     * @param array<string, mixed> $xAxis
     * @param list<array<string, mixed>> $yAxes
     * @param list<array{name: string, data: list<array{int|float, int|float|null}>, type?: string, axis?: int, color?: ChartColor|string, visible?: bool, auxiliary?: bool, showPoints?: bool, symbolSize?: int|float, barWidth?: int|float, highlightUntil?: int|float, z?: int, smooth?: bool, dashed?: bool, pointColorThresholds?: list<array{above: int|float, color: ChartColor|string}>, pointColorFallback?: ChartColor|string, step?: bool, stack?: string, target?: int|float, fillOpacity?: float, annotations?: list<array{x: int|float, y: int|float, text: string, align?: string, offsetX?: int|float, offsetY?: int|float}>, markings?: list<array{axis: string, from: int|float, to?: int|float, color?: ChartColor|string, opacity?: float}>}> $series
     * @param array{activityId: int, mode: 'time'|'distance', distanceByTime?: list<array{int|float, int|float|null}>}|null $route
     * @throws InvalidArgumentException
     */
    public function __construct(
        private string $id,
        private int $width,
        private int $height,
        private array $xAxis,
        private array $yAxes,
        private array $series,
        private bool $showLegend = true,
        private bool $zoom = false,
        private bool $selection = false,
        private ?array $route = null
    ) {
        if ($id === '' || $width <= 0 || $height <= 0 || $yAxes === []) {
            throw new InvalidArgumentException('A chart requires an identifier, positive dimensions and at least one y-axis.');
        }
    }

    /**
     * @return array{id: string, width: int, height: int, specification: string}
     * @throws JsonException
     */
    public function templateData(): array
    {
        return [
            'id' => $this->id,
            'width' => $this->width,
            'height' => $this->height,
            'specification' => json_encode([
                'xAxis' => $this->xAxis === [] ? (object) [] : $this->xAxis,
                'yAxes' => array_map(static fn (array $axis): object => (object) $axis, $this->yAxes),
                'series' => $this->series,
                'showLegend' => $this->showLegend,
                'zoom' => $this->zoom,
                ...($this->selection ? [
                    'selection' => true,
                ] : []),
                ...($this->route === null ? [] : [
                    'route' => $this->route,
                ]),
            ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
        ];
    }
}
