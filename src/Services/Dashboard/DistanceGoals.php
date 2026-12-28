<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Entity\Account;
use App\Entity\Plugin;
use App\Repository\PluginRepository;
use App\Services\PluginConfigurationStorageInterface;

/**
 * Goals for the running sport, which are part of the configuration of the Goals panel.
 */
final readonly class DistanceGoals
{
    private const string PANEL_KEY = 'RunalyzePluginPanel_Ziele';

    public function __construct(
        private PluginRepository $pluginRepository,
        private PluginConfigurationStorageInterface $configurationStorage
    ) {}

    /**
     * @return ?float [km] null without a goal
     */
    public function weekly(Account $account): ?float
    {
        $panel = $this->pluginRepository->findForAccountAndKey($account, self::PANEL_KEY);

        if (! $panel instanceof Plugin || $panel->isInactive()) {
            return null;
        }

        $id = (int) $panel->getId();
        $goal = $this->configurationStorage->loadForPlugins([$id])[$id]['ziel_woche'] ?? '0';

        return is_numeric($goal) && is_finite((float) $goal) && (float) $goal > 0.0 ? (float) $goal : null;
    }
}
