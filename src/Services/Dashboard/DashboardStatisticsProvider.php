<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Entity\Plugin as PluginInstallation;
use App\Plugin\Statistics\StatisticsInterface;
use App\Plugin\Statistics\StatisticsRegistry;
use App\Services\PluginSettingsProvider;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * @phpstan-type StatisticsLink array{label: string, icon: string, href: string, active: bool}
 */
final readonly class DashboardStatisticsProvider
{
    public function __construct(
        private PluginSettingsProvider $pluginSettingsProvider,
        private StatisticsRegistry $statisticsRegistry,
        private UrlGeneratorInterface $urlGenerator
    ) {}

    /**
     * Selects the first active statistic if no other one is requested.
     *
     * @throws InvalidArgumentException if the requested plugin does not exist
     * @throws LogicException if there is no authenticated account
     */
    public function selectPlugin(?int $requestedId = null): ?int
    {
        if ($requestedId !== null) {
            $requested = array_find($this->pluginSettingsProvider->getInstalledPluginData(), static fn (array $plugin): bool => $plugin['id'] === $requestedId)
                ?? throw new InvalidArgumentException(sprintf('No plugin found for id "%d".', $requestedId));

            if ($requested['active'] !== PluginInstallation::STATE_INACTIVE) {
                return $requestedId;
            }
        }

        return array_key_first($this->statistics());
    }

    /**
     * @return list<StatisticsLink> active statistics, without hidden ones
     * @throws LogicException if there is no authenticated account
     */
    #[AsTwigFunction(name: 'statistics_navigation')]
    public function navigation(?int $selectedId): array
    {
        $statistics = $this->statistics();

        return array_map(fn (int $id, StatisticsInterface $statistic): array => [
            'label' => $statistic->getName(),
            'icon' => $statistic->getIcon(),
            'href' => $this->urlGenerator->generate('plugin-display', [
                'id' => $id,
            ]),
            'active' => $id === $selectedId,
        ], array_keys($statistics), $statistics);
    }

    /**
     * @return array<int, StatisticsInterface> active statistics by plugin id
     */
    private function statistics(): array
    {
        $statistics = [];
        foreach ($this->pluginSettingsProvider->getInstalledPluginData() as $plugin) {
            $statistic = $plugin['type'] === PluginInstallation::TYPE_STAT && $plugin['active'] === PluginInstallation::STATE_ACTIVE
                ? $this->statisticsRegistry->find($plugin['key'])
                : null;

            if ($statistic instanceof StatisticsInterface) {
                $statistics[$plugin['id']] = $statistic;
            }
        }

        return $statistics;
    }
}
