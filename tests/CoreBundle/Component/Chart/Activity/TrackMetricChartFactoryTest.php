<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackMetricChartFactory;
use Runalyze\Data\Cadence\General;
use Runalyze\Data\Cadence\Running;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\View\Activity\Plot\Series\DataCollector;

#[Group('default')]
final class TrackMetricChartFactoryTest extends TestCase
{
    public function testRunningCadencePreservesGapsAndUsesRecordedAverage(): void
    {
        $chart = new TrackMetricChartFactory()->createCadence(
            42,
            $this->collector(DataCollector::X_AXIS_TIME, [
                1000 => 93,
                2000 => null,
                3000 => 75.9,
                4000 => 0,
            ]),
            new Running(),
            88,
            new DistanceUnitSystem(),
            $this->collector(DataCollector::X_AXIS_TIME, [
                1000 => 0.1,
                2000 => 0.2,
            ])
        );

        $spec = $this->specification($chart);
        $this->assertSame('cadence_42', $chart->templateData()['css_id']);
        $this->assertSame([[1000, 186.0], [2000, null], [3000, 150.0], [4000, 0.0]], $spec['series'][0]['data']);
        $this->assertSame('spm', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame('scatter', $spec['series'][0]['type']);
        $this->assertSame([185, 173, 162, 151], array_column($spec['series'][0]['pointColorThresholds'], 'above'));
        $this->assertEqualsWithDelta(176.0, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertSame('avg: 176 spm', $spec['series'][0]['annotations'][0]['text']);
        $this->assertSame([[1000, 0.1], [2000, 0.2]], $spec['route']['distanceByTime']);
        $this->assertTrue($spec['selection']);
    }

    public function testCyclingCadenceHasNoRunningThresholdsAndUsesAvailableValuesForAverage(): void
    {
        $chart = new TrackMetricChartFactory()->createCadence(
            42,
            $this->collector(DataCollector::X_AXIS_DISTANCE, [
                '0.5' => 80,
                '1.5' => null,
                '2.5' => 100,
            ]),
            new General(),
            null,
            new DistanceUnitSystem(DistanceUnitSystem::IMPERIAL)
        );

        $spec = $this->specification($chart);
        $this->assertSame([[0.5, 80.0], [1.5, null], [2.5, 100.0]], $spec['series'][0]['data']);
        $this->assertSame('rpm', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame('mi', $spec['xAxis']['formatter']['unit']);
        $this->assertSame([], $spec['series'][0]['pointColorThresholds']);
        $this->assertEqualsWithDelta(90.0, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertArrayNotHasKey('route', $spec);
    }

    public function testStrideLengthConvertsMeasurementsAndRecordedAverageToMeters(): void
    {
        $spec = $this->specification(new TrackMetricChartFactory()->createStrideLength(
            42,
            $this->collector(DataCollector::X_AXIS_INDEX, [100, 120, null]),
            110,
            new DistanceUnitSystem()
        ));

        $this->assertSame([[0, 1.0], [1, 1.2], [2, null]], $spec['series'][0]['data']);
        $this->assertSame('m', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertFalse($spec['xAxis']['show']);
        $this->assertEqualsWithDelta(1.1, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
    }

    public function testImperialStrideLengthConvertsAverageAndMeasurementsToFeet(): void
    {
        $spec = $this->specification(new TrackMetricChartFactory()->createStrideLength(
            42,
            $this->collector(DataCollector::X_AXIS_TIME, [120]),
            100,
            new DistanceUnitSystem(DistanceUnitSystem::IMPERIAL)
        ));

        $this->assertSame('ft', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertEqualsWithDelta(3.937008, $spec['series'][0]['data'][0][1], 0.000001);
        $this->assertEqualsWithDelta(3.28, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
    }

    public function testRespirationRatePreservesGapsAndAnnotatesActualExtrema(): void
    {
        $spec = $this->specification(new TrackMetricChartFactory()->createRespirationRate(
            42,
            $this->collector(DataCollector::X_AXIS_TIME, [
                1000 => 12.5,
                2000 => null,
                3000 => 20.5,
            ]),
            new DistanceUnitSystem(),
            true
        ));

        $this->assertSame([[1000, 12.5], [2000, null], [3000, 20.5]], $spec['series'][0]['data']);
        $this->assertSame('brpm', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame('line', $spec['series'][0]['type']);
        $this->assertTrue($spec['series'][0]['smooth']);
        $this->assertEqualsWithDelta(16.5, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertSame([
            'x' => 3000,
            'y' => 20.5,
            'text' => '21brpm',
        ], $spec['series'][0]['annotations'][1]);
        $this->assertSame([
            'x' => 1000,
            'y' => 12.5,
            'text' => '13brpm',
        ], $spec['series'][0]['annotations'][2]);
    }

    public function testMissingMeasurementsProduceNoChart(): void
    {
        $chart = new TrackMetricChartFactory()->createRespirationRate(
            42,
            $this->collector(DataCollector::X_AXIS_INDEX, [null, INF]),
            new DistanceUnitSystem(),
            false
        );

        $this->assertNull($chart->templateData()['chart']);
    }

    /**
     * @param array<int|string, int|float|null> $data
     */
    private function collector(int $axis, array $data): DataCollector
    {
        $collector = $this->createStub(DataCollector::class);
        $collector->method('xAxis')->willReturn($axis);
        $collector->method('data')->willReturn($data);

        return $collector;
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
