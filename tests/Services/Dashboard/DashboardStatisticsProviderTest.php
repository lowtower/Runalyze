<?php

declare(strict_types=1);

namespace App\Tests\Services\Dashboard;

use App\Entity\Account;
use App\Entity\Plugin;
use App\Plugin\Panel\PanelRegistry;
use App\Plugin\Statistics\StatisticsInterface;
use App\Plugin\Statistics\StatisticsRegistry;
use App\Repository\PluginRepository;
use App\Services\Dashboard\DashboardStatisticsProvider;
use App\Services\PluginDiscovery;
use App\Services\PluginInstallationManager;
use App\Services\PluginSettingsProvider;
use App\Tests\Fake\FakeTranslator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

final class DashboardStatisticsProviderTest extends TestCase
{
    public function testItSelectsTheFirstActivePluginByDefault(): void
    {
        $provider = $this->createProvider([
            $this->pluginData(17, Plugin::STATE_ACTIVE, 1),
            $this->pluginData(18, Plugin::STATE_ACTIVE, 2),
        ]);

        $this->assertSame(17, $provider->selectPlugin());
    }

    public function testItSelectsTheRequestedActivePlugin(): void
    {
        $provider = $this->createProvider([
            $this->pluginData(17, Plugin::STATE_ACTIVE, 1),
            $this->pluginData(23, Plugin::STATE_ACTIVE, 2),
        ]);

        $this->assertSame(23, $provider->selectPlugin(23));
    }

    public function testItFallsBackToTheFirstActivePluginWhenTheRequestedPluginIsInactive(): void
    {
        $provider = $this->createProvider([
            $this->pluginData(17, Plugin::STATE_ACTIVE, 1),
            $this->pluginData(23, Plugin::STATE_INACTIVE, 2),
        ]);

        $this->assertSame(17, $provider->selectPlugin(23));
    }

    public function testItSelectsNoPluginWhenNoStatisticsAreActive(): void
    {
        $provider = $this->createProvider([
            $this->pluginData(17, Plugin::STATE_INACTIVE, 1),
        ]);

        $this->assertNull($provider->selectPlugin());
        $this->assertSame([], $provider->navigation(null));
    }

    public function testUnknownRequestedPluginIsNotSilentlyReplaced(): void
    {
        $provider = $this->createProvider([]);

        $this->expectException(InvalidArgumentException::class);

        $provider->selectPlugin(999);
    }

    public function testRequestedInstalledPluginCanBeSelectedEvenWhenItIsNotAStatistic(): void
    {
        $provider = $this->createProvider([
            $this->pluginData(41, Plugin::STATE_ACTIVE, 1, Plugin::TYPE_PANEL, 'TestPanel'),
        ]);

        $this->assertSame(41, $provider->selectPlugin(41));
        $this->assertSame([], $provider->navigation(41));
    }

    public function testTheNavigationMarksTheSelectedStatisticAndGroupsVariousStatistics(): void
    {
        $provider = $this->createProvider([
            $this->pluginData(17, Plugin::STATE_ACTIVE, 1),
            $this->pluginData(31, Plugin::STATE_HIDDEN, 2),
            $this->pluginData(32, Plugin::STATE_INACTIVE, 3),
        ]);

        $this->assertSame([
            [
                'label' => 'Test statistics',
                'icon' => 'trophy',
                'href' => '/plugin/17',
                'active' => false,
                'children' => [],
            ],
            [
                'label' => 'Miscellaneous',
                'icon' => 'ellipsis',
                'href' => '',
                'active' => true,
                'children' => [
                    [
                        'label' => 'Test statistics',
                        'icon' => 'trophy',
                        'href' => '/plugin/31',
                        'active' => true,
                    ],
                ],
            ],
        ], $provider->navigation(31));
    }

    /**
     * @param list<array{id: int, key: string, type: string, active: int, order: int}> $data
     */
    private function createProvider(array $data): DashboardStatisticsProvider
    {
        $repository = $this->createStub(PluginRepository::class);
        $repository->method('findDataForAccount')->willReturn($data);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn(new Account(1_700_000_000));

        $tokenStorage = $this->createStub(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn($token);

        $panels = new PanelRegistry([]);
        $statistic = $this->createStub(StatisticsInterface::class);
        $statistic->method('getKey')->willReturn('TestStatistic');
        $statistic->method('getName')->willReturn('Test statistics');
        $statistic->method('getIcon')->willReturn('trophy');
        $statistics = new StatisticsRegistry([$statistic]);

        $routes = new RouteCollection();
        $routes->add('plugin-display', new Route('/plugin/{id}'));

        return new DashboardStatisticsProvider(new PluginSettingsProvider(
            new PluginInstallationManager($repository, $tokenStorage, $panels, $statistics),
            new PluginDiscovery($panels, $statistics),
            $panels,
            $statistics
        ), $statistics, new UrlGenerator($routes, new RequestContext()), new FakeTranslator());
    }

    /**
     * @return array{id: int, key: string, type: string, active: int, order: int}
     */
    private function pluginData(
        int $id,
        int $active,
        int $order,
        string $type = Plugin::TYPE_STAT,
        string $key = 'TestStatistic'
    ): array {
        return [
            'id' => $id,
            'key' => $key,
            'type' => $type,
            'active' => $active,
            'order' => $order,
        ];
    }
}
