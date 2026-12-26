<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity\Collector;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\HrvSeries;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\PoincareCollector;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class PoincareCollectorTest extends \PHPUnit\Framework\TestCase
{
    public function testPairsWithinFilterAreCollected(): void
    {
        $collector = new PoincareCollector(
            new HrvSeries([
                HrvSeries::DATA => [500, 550, 600],
            ])
        );

        $this->assertSame(
            [
                [500, 550],
                [550, 600],
            ],
            $collector->pairs()
        );
    }

    public function testPairsExceedingFilterAreExcluded(): void
    {
        $collector = new PoincareCollector(
            new HrvSeries([
                HrvSeries::DATA => [500, 800],
            ]),
            200
        );

        $this->assertSame([], $collector->pairs());
    }

    public function testDifferenceExactlyAtFilterIsExcluded(): void
    {
        $collector = new PoincareCollector(
            new HrvSeries([
                HrvSeries::DATA => [500, 700],
            ]),
            200
        );

        $this->assertSame([], $collector->pairs());
    }

    public function testDifferenceJustBelowFilterIsIncluded(): void
    {
        $collector = new PoincareCollector(
            new HrvSeries([
                HrvSeries::DATA => [500, 699],
            ]),
            200
        );

        $this->assertSame(
            [
                [500, 699],
            ],
            $collector->pairs()
        );
    }

    public function testCustomFilterIsRespected(): void
    {
        $collector = new PoincareCollector(
            new HrvSeries([
                HrvSeries::DATA => [500, 530],
            ]),
            20
        );

        $this->assertSame([], $collector->pairs());
    }

    public function testSingleValueProducesEmptyPlotData(): void
    {
        $collector = new PoincareCollector(
            new HrvSeries([
                HrvSeries::DATA => [500],
            ])
        );

        $this->assertSame([], $collector->pairs());
    }

    public function testEmptyDataProducesEmptyPlotData(): void
    {
        $collector = new PoincareCollector(
            new HrvSeries([
                HrvSeries::DATA => [],
            ])
        );

        $this->assertSame([], $collector->pairs());
    }

    public function testNegativeDifferenceIsHandledBySameFilter(): void
    {
        $collectorDescending = new PoincareCollector(
            new HrvSeries([
                HrvSeries::DATA => [600, 550],
            ]),
            100
        );

        $collectorAscending = new PoincareCollector(
            new HrvSeries([
                HrvSeries::DATA => [550, 600],
            ]),
            100
        );

        $this->assertSame(
            [
                [600, 550],
            ],
            $collectorDescending->pairs()
        );

        $this->assertSame(
            [
                [550, 600],
            ],
            $collectorAscending->pairs()
        );
    }

    public function testPairsContainAllDataPointsWithoutDeduplication(): void
    {
        $collector = new PoincareCollector(
            new HrvSeries([
                HrvSeries::DATA => [500, 510, 500, 520],
            ])
        );

        $this->assertSame(
            [
                [500, 510],
                [510, 500],
                [500, 520],
            ],
            $collector->pairs()
        );
    }

    public function testPairsIgnoreMissingValues(): void
    {
        $collector = new PoincareCollector(
            new HrvSeries([
                HrvSeries::DATA => [500, null, 510, 520],
            ])
        );

        $this->assertSame([[510, 520]], $collector->pairs());
    }
}
