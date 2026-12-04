<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TemperatureChartFactory;
use Runalyze\Configuration;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Parameter\Application\TemperatureUnit;

#[Group('default')]
final class TemperatureChartFactoryTest extends TestCase
{
    public function testFahrenheitTimeChartPreservesGapsAndRouteDistancesInKilometers(): void
    {
        $chart = new TemperatureChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(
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
        $chart = new TemperatureChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(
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

    /**
     * @param list<int> $expectedTimes
     */
    #[DataProvider('distancePrecisions')]
    public function testDistanceBasedSamplingUsesFractionalKilometerSteps(string $setting, array $expectedTimes): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20, 30, 40, 50, 60, 70, 80],
            Trackdata::DISTANCE => [0.0, 0.125, 0.25, 0.375, 0.5, 0.625, 0.75, 0.875, 1.0],
            Trackdata::TEMPERATURE => array_fill(0, 9, 10),
        ]);

        $configuration = Configuration::ActivityView();
        $precision = $configuration->plotPrecision();
        $previousPrecision = $precision->valueAsString();
        $previousTimeAxis = $configuration->usesTimeAsXAxis();

        try {
            $precision->setFromString($setting);
            $configuration->setValues([
                'TRAINING_PLOT_XAXIS_TIME' => 'true',
            ]);

            $chart = new TemperatureChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(
                42,
                new DataCollector($trackdata, Trackdata::TEMPERATURE),
                new TemperatureUnit(),
                new DistanceUnitSystem(),
                false
            )->templateData();

            $this->assertNotNull($chart['chart']);
            $specification = json_decode($chart['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(
                array_map(static fn (int $time): array => [$time, 10.0], $expectedTimes),
                $specification['series'][0]['data']
            );
        } finally {
            $precision->setFromString($previousPrecision);
            $configuration->setValues([
                'TRAINING_PLOT_XAXIS_TIME' => $previousTimeAxis ? 'true' : 'false',
            ]);
        }
    }

    /**
     * @return iterable<string, array{string, list<int>}>
     */
    public static function distancePrecisions(): iterable
    {
        yield '50 meters' => ['50m', [10000, 20000, 30000, 40000, 50000, 60000, 70000, 80000]];
        yield '100 meters' => ['100m', [10000, 20000, 30000, 40000, 50000, 60000, 70000, 80000]];
        yield '200 meters' => ['200m', [20000, 40000, 60000, 80000]];
        yield '500 meters' => ['500m', [40000, 80000]];
    }

    public function testIndexChartDoesNotExposeRouteData(): void
    {
        $chart = new TemperatureChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(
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
        $chart = new TemperatureChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(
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
        $chart = new TemperatureChartFactory(new \Runalyze\Tests\Fake\FakeTranslator())->create(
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
