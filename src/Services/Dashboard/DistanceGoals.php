<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Entity\Account;
use App\Entity\Plugin;
use App\Repository\PluginRepository;
use App\Repository\SportRepository;
use App\Services\Configuration\ConfigurationManager;
use App\Services\PluginConfigurationStorageInterface;

/**
 * Goals for the running sport, which are part of the configuration of the Goals panel.
 * The main sport is of interest as long as there is no goal.
 */
final readonly class DistanceGoals
{
    private const string PANEL_KEY = 'RunalyzePluginPanel_Ziele';

    public function __construct(
        private PluginRepository $pluginRepository,
        private PluginConfigurationStorageInterface $configurationStorage,
        private ConfigurationManager $configurationManager,
        private SportRepository $sportRepository
    ) {}

    public function weekly(Account $account): DistanceGoal
    {
        return $this->goal($account, 'ziel_woche');
    }

    public function monthly(Account $account): DistanceGoal
    {
        return $this->goal($account, 'ziel_mon');
    }

    private function goal(Account $account, string $key): DistanceGoal
    {
        $distance = $this->distance($account, $key);
        $general = $this->configurationManager->getList($account)->getGeneral();
        $sportId = $distance === null ? $general->getMainSport() : $general->getRunningSport();
        $sport = $this->sportRepository->findOneBy([
            'id' => $sportId,
            'account' => $account,
        ]);

        return new DistanceGoal($sportId, $sport?->getName() ?? '', $distance);
    }

    private function distance(Account $account, string $key): ?float
    {
        $panel = $this->pluginRepository->findForAccountAndKey($account, self::PANEL_KEY);

        if (! $panel instanceof Plugin || $panel->isInactive()) {
            return null;
        }

        $id = (int) $panel->getId();
        $distance = $this->configurationStorage->loadForPlugins([$id])[$id][$key] ?? '0';

        return is_numeric($distance) && is_finite((float) $distance) && (float) $distance > 0.0 ? (float) $distance : null;
    }
}
