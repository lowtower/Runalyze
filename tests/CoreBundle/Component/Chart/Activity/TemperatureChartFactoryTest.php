<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TemperatureChartFactory;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Parameter\Application\TemperatureUnit;
use Runalyze\View\Activity\Plot\Series\DataCollector;

#[Group('default')]
final class TemperatureChartFactoryTest extends TestCase
{
    public function testFahrenheitTimeChartPreservesGapsAndRouteDistancesInKilometers(): void
    {
        $chart = new TemperatureChartFactory()->create(
            42,
            $this->collector(DataCollector::X_AXIS_TIME, [
                1000 => 0,
                2000 => null,
                3000 => 10,
            ]),
            new TemperatureUnit(TemperatureUnit::FAHRENHEIT),
            new DistanceUnitSystem(DistanceUnitSystem::IMPERIAL),
            true,
            $this->collector(DataCollector::X_AXIS_TIME, [
                1000 => 0.1,
                2000 => 0.2,
                3000 => 0.3,
            ])
        )->templateData();

        $this->assertSame('temperature_42', $chart['css_id']);
        $this->assertNotNull($chart['chart']);
        $specification = json_decode($chart['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([[1000, 32.0], [2000, null], [3000, 50.0]], $specification['series'][0]['data']);
        $this->assertSame('°F', $specification['yAxes'][0]['formatter']['unit']);
        $this->assertSame('duration', $specification['xAxis']['formatter']['kind']);
        $this->assertTrue($specification['series'][0]['smooth']);
        $this->assertTrue($specification['selection']);
        $this->assertEqualsWithDelta(41.0, $specification['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertSame('avg: 41 °F', $specification['series'][0]['annotations'][0]['text']);
        $this->assertSame([
            'activityId' => 42,
            'mode' => 'time',
            'distanceByTime' => [[1000, 0.1], [2000, 0.2], [3000, 0.3]],
        ], $specification['route']);
    }

    public function testDistanceChartUsesPreferredUnitsWithoutConvertingMapCoordinates(): void
    {
        $chart = new TemperatureChartFactory()->create(
            42,
            $this->collector(DataCollector::X_AXIS_DISTANCE, [
                '1.5' => -5,
                '0.5' => 0,
            ]),
            new TemperatureUnit(),
            new DistanceUnitSystem(DistanceUnitSystem::IMPERIAL),
            false,
            $this->collector(DataCollector::X_AXIS_DISTANCE, [
                '0.5' => 0.5,
                '1.5' => 1.5,
            ])
        )->templateData();

        $this->assertNotNull($chart['chart']);
        $specification = json_decode($chart['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([[0.5, 0.0], [1.5, -5.0]], $specification['series'][0]['data']);
        $this->assertSame('mi', $specification['xAxis']['formatter']['unit']);
        $this->assertEqualsWithDelta(DistanceUnitSystem::MILE_MULTIPLIER, $specification['xAxis']['formatter']['factor'], PHP_FLOAT_EPSILON);
        $this->assertSame('°C', $specification['yAxes'][0]['formatter']['unit']);
        $this->assertFalse($specification['series'][0]['smooth']);
        $this->assertSame([
            'activityId' => 42,
            'mode' => 'distance',
        ], $specification['route']);
    }

    public function testIndexChartDoesNotExposeRouteData(): void
    {
        $chart = new TemperatureChartFactory()->create(
            42,
            $this->collector(DataCollector::X_AXIS_INDEX, [0]),
            new TemperatureUnit(),
            new DistanceUnitSystem(),
            false,
            $this->collector(DataCollector::X_AXIS_INDEX, [0])
        )->templateData();

        $this->assertNotNull($chart['chart']);
        $specification = json_decode($chart['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertFalse($specification['xAxis']['show']);
        $this->assertSame([[0, 0.0]], $specification['series'][0]['data']);
        $this->assertArrayNotHasKey('route', $specification);
    }

    public function testPrivateOrUnavailableRouteIsNotSerialized(): void
    {
        $chart = new TemperatureChartFactory()->create(
            42,
            $this->collector(DataCollector::X_AXIS_TIME, [
                1000 => 0,
            ]),
            new TemperatureUnit(),
            new DistanceUnitSystem(),
            false
        )->templateData();

        $this->assertNotNull($chart['chart']);
        $specification = json_decode($chart['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey('route', $specification);
    }

    public function testMissingMeasurementsProduceNoChart(): void
    {
        $chart = new TemperatureChartFactory()->create(
            42,
            $this->collector(DataCollector::X_AXIS_TIME, [
                1000 => null,
                2000 => INF,
            ]),
            new TemperatureUnit(),
            new DistanceUnitSystem(),
            false
        )->templateData();

        $this->assertNull($chart['chart']);
        $this->assertSame('temperature_42', $chart['css_id']);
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
}
