<?php

declare(strict_types=1);

namespace App\Tests\Services;

use App\Plugin\Panel\PanelInterface;
use App\Plugin\Panel\PanelRegistry;
use App\Plugin\Statistics\StatisticsInterface;
use App\Plugin\Statistics\StatisticsRegistry;
use App\Services\PluginDiscovery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('plugin')]
final class PluginDiscoveryTest extends TestCase
{
    public function testReturnsSortedKeysFromBothRegistries(): void
    {
        $panel = $this->createStub(PanelInterface::class);
        $panel->method('getKey')->willReturn('Sports');

        $statistic = $this->createStub(StatisticsInterface::class);
        $statistic->method('getKey')->willReturn('Analysis');

        $discovery = new PluginDiscovery(
            new PanelRegistry([$panel]),
            new StatisticsRegistry([$statistic])
        );

        $this->assertSame(['Analysis', 'Sports'], $discovery->findAvailablePluginKeys());
    }

    public function testReturnsNoKeysWhenBothRegistriesAreEmpty(): void
    {
        $discovery = new PluginDiscovery(
            new PanelRegistry([]),
            new StatisticsRegistry([])
        );

        $this->assertSame([], $discovery->findAvailablePluginKeys());
    }
}
