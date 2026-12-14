<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity\Collector;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollectorForArray;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollectorForStrideLength;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollectorWithRoute;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollectorWithSwimdata;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackChartData;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Configuration;
use Runalyze\Model\Route\Entity as Route;
use Runalyze\Model\Swimdata\Entity as Swimdata;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;

#[Group('default')]
final class DataCollectorTest extends TestCase
{
    public function testRejectsUnavailableTrackMeasurement(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Trackdata has no data for "temperature".');

        new DataCollector(new Trackdata([], new FakeTranslator()), Trackdata::TEMPERATURE, new FakeTranslator());
    }

    public function testRejectsUnavailableCadenceForStrideLength(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Trackdata has no data for "cadence".');

        new DataCollectorForStrideLength(new Trackdata([], new FakeTranslator()), new FakeTranslator());
    }

    public function testRejectsUnavailableRouteMeasurement(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DataCollectorWithRoute(new Trackdata([], new FakeTranslator()), Route::ELEVATIONS_ORIGINAL, new Route(), new FakeTranslator());
    }

    public function testRejectsUnavailableSwimmingMeasurement(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $translator = new FakeTranslator();
        new DataCollectorWithSwimdata(new Trackdata([], $translator), Swimdata::STROKE, new Swimdata([], $translator), $translator);
    }

    public function testRejectsMismatchedArraySize(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10],
            Trackdata::DISTANCE => [0.0, 0.125],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Provided data must be of same size as trackdata.');

        new DataCollectorForArray($trackdata, [10.0], new FakeTranslator());
    }

    /**
     * @param list<array{int, float}> $expected
     */
    #[DataProvider('arraySamplingModes')]
    public function testArraySamplingRetainsInterpolationSemantics(bool $interpolate, array $expected): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20],
            Trackdata::DISTANCE => [0.0, 0.125, 0.25],
        ]);

        $configuration = Configuration::ActivityView();
        $precision = $configuration->plotPrecision();
        $previousPrecision = $precision->valueAsString();
        $previousTimeAxis = $configuration->usesTimeAsXAxis();

        try {
            $precision->setFromString('200points');
            $configuration->setValues([
                'TRAINING_PLOT_XAXIS_TIME' => 'true',
            ]);

            $collector = new DataCollectorForArray($trackdata, [10.0, 20.0, 30.0], new FakeTranslator(), $interpolate);

            $this->assertSame(DataCollector::X_AXIS_TIME, $collector->xAxis());
            $this->assertSame($expected, new TrackChartData(new FakeTranslator())->points($collector));
        } finally {
            $precision->setFromString($previousPrecision);
            $configuration->setValues([
                'TRAINING_PLOT_XAXIS_TIME' => $previousTimeAxis ? 'true' : 'false',
            ]);
        }
    }

    public function testCollectorsPreserveMeasurementsWithoutRegistry(): void
    {
        $translator = new FakeTranslator();
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20],
            Trackdata::DISTANCE => [0.0, 0.025, 0.05],
            Trackdata::CADENCE => [75, 75, 75],
            Trackdata::TEMPERATURE => [12, 12, 12],
        ], $translator);
        $route = new Route([
            Route::ELEVATIONS_ORIGINAL => [100, 120, 140],
        ]);
        $swimdata = new Swimdata([
            Swimdata::STROKE => [20, 22, 24],
        ], $translator);
        $configuration = Configuration::ActivityView($translator);
        $precision = $configuration->plotPrecision();
        $previousPrecision = $precision->valueAsString();
        $previousTimeAxis = $configuration->usesTimeAsXAxis();
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $precision->setFromString('200points');
            $configuration->setValues([
                'TRAINING_PLOT_XAXIS_TIME' => 'true',
            ]);
            $chartData = new TrackChartData($translator);

            $collector = new DataCollector($trackdata, Trackdata::TEMPERATURE, $translator);
            $this->assertSame(DataCollector::X_AXIS_TIME, $collector->xAxis());
            $this->assertSame([[10000, 12.0], [20000, 12.0]], $chartData->points($collector));

            $collector = new DataCollectorForArray($trackdata, [10.0, 20.0, 30.0], $translator);
            $this->assertSame([[10000, 10.0], [20000, 20.0]], $chartData->points($collector));

            $collector = new DataCollectorForStrideLength($trackdata, $translator);
            $this->assertSame([[10000, 100.0], [20000, 100.0]], $chartData->points($collector));

            $collector = new DataCollectorWithRoute($trackdata, Route::ELEVATIONS_ORIGINAL, $route, $translator);
            $this->assertSame([[10000, 110.0], [20000, 140.0]], $chartData->points($collector));

            $collector = new DataCollectorWithSwimdata($trackdata, Swimdata::STROKE, $swimdata, $translator);
            $this->assertSame([[10000, 21.0], [20000, 24.0]], $chartData->points($collector));

            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
            $precision->setFromString($previousPrecision);
            $configuration->setValues([
                'TRAINING_PLOT_XAXIS_TIME' => $previousTimeAxis ? 'true' : 'false',
            ]);
        }
    }

    public function testExplicitAccountPreferencesAreIsolatedAcrossCollectors(): void
    {
        $translator = new FakeTranslator();
        $time = new RunalyzeConfigurationList($translator, [
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
            'activity-view.TRAINING_PLOT_PRECISION' => '200points',
        ])->getActivityView();
        $distance = new RunalyzeConfigurationList($translator, [
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'false',
            'activity-view.TRAINING_PLOT_PRECISION' => '50m',
        ])->getActivityView();
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20],
            Trackdata::DISTANCE => [0.0, 0.025, 0.05],
            Trackdata::CADENCE => [75, 75, 75],
            Trackdata::TEMPERATURE => [12, 12, 12],
        ], $translator);
        $route = new Route([
            Route::ELEVATIONS_ORIGINAL => [100, 120, 140],
        ]);
        $swimdata = new Swimdata([
            Swimdata::STROKE => [20, 22, 24],
        ], $translator);
        $chartData = new TrackChartData($translator);

        foreach ([$time, $distance, $time] as $settings) {
            $collectors = [
                new DataCollector($trackdata, Trackdata::TEMPERATURE, $translator, $settings),
                new DataCollectorForArray($trackdata, [10.0, 20.0, 30.0], $translator, activityView: $settings),
                new DataCollectorForStrideLength($trackdata, $translator, $settings),
                new DataCollectorWithRoute($trackdata, Route::ELEVATIONS_ORIGINAL, $route, $translator, $settings),
                new DataCollectorWithSwimdata($trackdata, Swimdata::STROKE, $swimdata, $translator, $settings),
            ];

            foreach ($collectors as $collector) {
                $this->assertSame($settings === $time ? DataCollector::X_AXIS_TIME : DataCollector::X_AXIS_DISTANCE, $collector->xAxis());
                $this->assertSame($settings === $time ? [10000, 20000] : [0.05], array_column($chartData->points($collector), 0));
            }
        }
    }

    /**
     * @return iterable<string, array{bool, list<array{int, float}>}>
     */
    public static function arraySamplingModes(): iterable
    {
        yield 'interpolated' => [true, [[10000, 10.0], [20000, 20.0]]];
        yield 'current samples' => [false, [[10000, 20.0], [20000, 30.0]]];
    }
}
