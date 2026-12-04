<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\HrvChartFactory;
use Runalyze\Model\HRV\Entity;

#[Group('default')]
final class HrvChartFactoryTest extends TestCase
{
    public function testRecordedTimestampsArePreservedAfterAnomalyFiltering(): void
    {
        $hrv = new Entity([
            Entity::DATA => [500, 3000, 510, 500],
        ]);
        [$intervals, $differences] = new HrvChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(42, $hrv, [0, 1, 2, 2]);

        $intervalSpec = $this->specification($intervals);
        $differenceSpec = $this->specification($differences);

        $this->assertSame('hrv_42', $intervals->templateData()['css_id']);
        $this->assertSame('hrv-sd_42', $differences->templateData()['css_id']);
        $this->assertSame([[0.0, 500.0], [2000.0, 510.0], [2000.0, 500.0]], $intervalSpec['series'][0]['data']);
        $this->assertSame([[2000.0, 10.0], [2000.0, -10.0]], $differenceSpec['series'][0]['data']);
        $this->assertSame('duration', $intervalSpec['xAxis']['formatter']['kind']);
        $this->assertSame('ms', $intervalSpec['yAxes'][0]['formatter']['unit']);
        $this->assertSame('scatter', $intervalSpec['series'][0]['type']);
        $this->assertFalse($intervalSpec['showLegend']);
        $this->assertArrayNotHasKey('selection', $intervalSpec);
        $this->assertArrayNotHasKey('route', $intervalSpec);
        $this->assertSame([500, 3000, 510, 500], $hrv->data());
    }

    public function testElapsedTimeIsReconstructedFromIntervalsWhenTotalMatches(): void
    {
        [$intervals, $differences] = new HrvChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(42, new Entity([
            Entity::DATA => [500, 510, 490, 500],
        ]), [0, 2]);

        $this->assertSame([[500.0, 500.0], [1010.0, 510.0], [1500.0, 490.0], [2000.0, 500.0]], $this->specification($intervals)['series'][0]['data']);
        $this->assertSame([[1010.0, 10.0], [1500.0, -20.0], [2000.0, 10.0]], $this->specification($differences)['series'][0]['data']);
    }

    public function testLegacyOneSecondCorrectionIsAppliedWhenTotalMatchesAfterCorrection(): void
    {
        [$intervals] = new HrvChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(42, new Entity([
            Entity::DATA => [500, 510, 520],
        ]), [0, 3]);

        $this->assertSame([[1000.0, 500.0], [2000.0, 510.0], [3000.0, 520.0]], $this->specification($intervals)['series'][0]['data']);
    }

    public function testInconsistentTotalTimeFallsBackToFilteredIndices(): void
    {
        [$intervals, $differences] = new HrvChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(42, new Entity([
            Entity::DATA => ['500', '0', '510', '500'],
        ]), [0, 60]);

        $specification = $this->specification($intervals);
        $this->assertFalse($specification['xAxis']['show']);
        $this->assertSame([[0, 500.0], [1, 510.0], [2, 500.0]], $specification['series'][0]['data']);
        $this->assertSame([[1, 10.0], [2, -10.0]], $this->specification($differences)['series'][0]['data']);
    }

    public function testMissingOrInvalidTimestampsUseIndices(): void
    {
        $hrv = new Entity([
            Entity::DATA => [500, 510],
        ]);

        foreach ([[], [0, null], [0, INF], [0, -1]] as $times) {
            [$intervals] = new HrvChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(null, $hrv, $times);
            $specification = $this->specification($intervals);
            $this->assertFalse($specification['xAxis']['show']);
            $this->assertSame([[0, 500.0], [1, 510.0]], $specification['series'][0]['data']);
        }
    }

    public function testEmptyFilteredDataAndSingleInterval(): void
    {
        [$intervals, $differences] = new HrvChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(42, new Entity([
            Entity::DATA => [0, null],
        ]));
        $this->assertNull($intervals->templateData()['chart']);
        $this->assertNull($differences->templateData()['chart']);

        [$intervals, $differences] = new HrvChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(42, new Entity([
            Entity::DATA => [500],
        ]));
        $this->assertSame([[0, 500.0]], $this->specification($intervals)['series'][0]['data']);
        $this->assertNull($differences->templateData()['chart']);
    }

    /**
     * @return array<string, mixed>
     */
    private function specification(ActivityChart $chart): array
    {
        $data = $chart->templateData()['chart'];
        $this->assertNotNull($data);

        return json_decode($data['specification'], true, flags: JSON_THROW_ON_ERROR);
    }
}
