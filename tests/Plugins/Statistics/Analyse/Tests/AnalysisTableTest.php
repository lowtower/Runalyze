<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Analyse\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Plugins\Statistics\Analyse\AnalysisTable;

#[Group('plugin')]
final class AnalysisTableTest extends TestCase
{
    public function testShareComparesAGroupWithAllGroupsOfThePeriod(): void
    {
        $table = new AnalysisTable();
        $table->add(1, 5, 10.0, 1200.0);
        $table->add(2, 5, 30.0, 6000.0);
        $table->add(1, 6, 20.0, 1800.0);

        $this->assertSame(25.0, $table->share(1, 5, 'distance'));
        $this->assertSame(16.7, $table->share(1, 5, 'duration'));
        $this->assertSame(50.0, $table->share(1, null, 'distance'));
    }

    public function testShareIsZeroWithoutActivitiesOrDistance(): void
    {
        $table = new AnalysisTable();
        $table->add(1, 5, 0.0, 1200.0);

        $this->assertSame(0.0, $table->share(1, 5, 'distance'));
        $this->assertSame(0.0, $table->share(1, 6, 'duration'));
        $this->assertSame(0.0, $table->share(2, null, 'duration'));
        $this->assertSame(0.0, new AnalysisTable()->share(1, null, 'duration'));
    }
}
