<?php

declare(strict_types=1);

namespace App\Services;

use App\Plugin\Panel\PanelRegistry;
use App\Plugin\Statistics\StatisticsRegistry;

final readonly class PluginDiscovery
{
    public function __construct(
        private PanelRegistry $panelRegistry,
        private StatisticsRegistry $statisticsRegistry
    ) {}

    /**
     * @return list<string>
     */
    public function findAvailablePluginKeys(): array
    {
        $keys = array_unique([...$this->panelRegistry->getKeys(), ...$this->statisticsRegistry->getKeys()]);
        sort($keys, SORT_STRING);

        return $keys;
    }
}
