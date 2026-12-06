<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart;

use InvalidArgumentException;
use JsonException;

final readonly class ChartDefinition
{
    /**
     * @param array<string, mixed> $xAxis
     * @param list<array<string, mixed>> $yAxes
     * @param list<array{name: string, data: list<array{int|float, int|float|null}>, type?: string, axis?: int, color?: string, visible?: bool, showPoints?: bool, step?: bool, stack?: string, target?: int|float, fillOpacity?: float, annotations?: list<array{x: int|float, y: int|float, text: string, offsetX?: int|float, offsetY?: int|float}>, markings?: list<array{axis: string, from: int|float, to?: int|float, color?: string}>}> $series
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
        private bool $zoom = false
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
            ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
        ];
    }
}
