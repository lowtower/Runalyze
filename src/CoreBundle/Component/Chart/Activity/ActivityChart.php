<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use JsonException;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;

final readonly class ActivityChart
{
    public function __construct(
        private string $key,
        private string $id,
        private ?ChartDefinition $chart,
        private ?string $error = null
    ) {}

    /**
     * @return array{key: string, css_id: string, chart: array{id: string, width: int, height: int, specification: string}|null, error?: string}
     * @throws JsonException
     */
    public function templateData(): array
    {
        return [
            'key' => $this->key,
            'css_id' => $this->id,
            'chart' => $this->chart?->templateData(),
            ...($this->error === null ? [] : [
                'error' => $this->error,
            ]),
        ];
    }
}
