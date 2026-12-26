<?php

declare(strict_types=1);

namespace App\Tests\Plugin\Statistics;

use App\Plugin\Statistics\StatisticsInterface;
use App\Plugin\Statistics\StatisticsRegistry;
use LogicException;
use PHPUnit\Framework\TestCase;

final class StatisticsRegistryTest extends TestCase
{
    public function testRejectsDuplicateInstallationKeys(): void
    {
        $statistic = $this->createStub(StatisticsInterface::class);
        $statistic->method('getKey')->willReturn('RunalyzePluginStat_MonthlyStats');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('already registered');
        new StatisticsRegistry([$statistic, $statistic]);
    }
}
