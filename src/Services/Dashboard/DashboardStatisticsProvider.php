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
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * @phpstan-type StatisticsLink array{label: string, icon: string, href: string, active: bool}
 * @phpstan-type StatisticsNavigation list<array{label: string, icon: string, href: string, active: bool, children: list<StatisticsLink>}>
 */
final readonly class DashboardStatisticsProvider
{
    public function __construct(
        private PluginSettingsProvider $pluginSettingsProvider,
        private StatisticsRegistry $statisticsRegistry,
        private UrlGeneratorInterface $urlGenerator,
        private TranslatorInterface $translator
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

        return array_key_first($this->statistics(PluginInstallation::STATE_ACTIVE));
    }

    /**
     * @return StatisticsNavigation
     * @throws LogicException if there is no authenticated account
     */
    #[AsTwigFunction(name: 'statistics_navigation')]
    public function navigation(?int $selectedId): array
    {
        $navigation = array_map(static fn (array $link): array => $link + [
            'children' => [],
        ], $this->links($this->statistics(PluginInstallation::STATE_ACTIVE), $selectedId));
        $miscellaneous = $this->links($this->statistics(PluginInstallation::STATE_HIDDEN), $selectedId);

        if ($miscellaneous !== []) {
            $navigation[] = [
                'label' => $this->translator->trans('Miscellaneous'),
                'icon' => 'ellipsis',
                'href' => '',
                'active' => array_any($miscellaneous, static fn (array $link): bool => $link['active']),
                'children' => $miscellaneous,
            ];
        }

        return $navigation;
    }

    /**
     * @return array<int, StatisticsInterface> installed statistics by plugin id
     */
    private function statistics(int $state): array
    {
        $statistics = [];
        foreach ($this->pluginSettingsProvider->getInstalledPluginData() as $plugin) {
            $statistic = $plugin['type'] === PluginInstallation::TYPE_STAT && $plugin['active'] === $state
                ? $this->statisticsRegistry->find($plugin['key'])
                : null;

            if ($statistic instanceof StatisticsInterface) {
                $statistics[$plugin['id']] = $statistic;
            }
        }

        return $statistics;
    }

    /**
     * @param array<int, StatisticsInterface> $statistics
     * @return list<StatisticsLink>
     */
    private function links(array $statistics, ?int $selectedId): array
    {
        return array_map(fn (int $id, StatisticsInterface $statistic): array => [
            'label' => $statistic->getName(),
            'icon' => $statistic->getIcon(),
            'href' => $this->urlGenerator->generate('plugin-display', [
                'id' => $id,
            ]),
            'active' => $id === $selectedId,
        ], array_keys($statistics), $statistics);
    }
}
