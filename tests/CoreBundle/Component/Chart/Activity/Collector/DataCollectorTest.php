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
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\ActivityView;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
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

        $translator = new FakeTranslator();
        new DataCollector(new Trackdata([]), Trackdata::TEMPERATURE, new ActivityView($translator));
    }

    public function testRejectsUnavailableCadenceForStrideLength(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Trackdata has no data for "cadence".');

        $translator = new FakeTranslator();
        new DataCollectorForStrideLength(new Trackdata([]), new ActivityView($translator));
    }

    public function testRejectsUnavailableRouteMeasurement(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $translator = new FakeTranslator();
        new DataCollectorWithRoute(new Trackdata([]), Route::ELEVATIONS_ORIGINAL, new Route(), new ActivityView($translator));
    }

    public function testRejectsUnavailableSwimmingMeasurement(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $translator = new FakeTranslator();
        new DataCollectorWithSwimdata(new Trackdata([]), Swimdata::STROKE, new Swimdata([]), new ActivityView($translator));
    }

    public function testRejectsMismatchedArraySize(): void
    {
        $translator = new FakeTranslator();
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10],
            Trackdata::DISTANCE => [0.0, 0.125],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Provided data must be of same size as trackdata.');

        new DataCollectorForArray($trackdata, [10.0], activityView: new ActivityView($translator));
    }

    /**
     * @param list<array{int, float}> $expected
     */
    #[DataProvider('arraySamplingModes')]
    public function testArraySamplingRetainsInterpolationSemantics(bool $interpolate, array $expected): void
    {
        $translator = new FakeTranslator();
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20],
            Trackdata::DISTANCE => [0.0, 0.125, 0.25],
        ]);
        $settings = new ActivityView($translator, [
            'TRAINING_PLOT_PRECISION' => '200points',
            'TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);

        $collector = new DataCollectorForArray($trackdata, [10.0, 20.0, 30.0], $settings, $interpolate);

        $this->assertSame(DataCollector::X_AXIS_TIME, $collector->xAxis());
        $this->assertSame($expected, new TrackChartData($translator)->points($collector));
    }

    public function testCollectorsPreserveMeasurementsWithoutRegistry(): void
    {
        $translator = new FakeTranslator();
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10, 20],
            Trackdata::DISTANCE => [0.0, 0.025, 0.05],
            Trackdata::CADENCE => [75, 75, 75],
            Trackdata::TEMPERATURE => [12, 12, 12],
        ]);
        $route = new Route([
            Route::ELEVATIONS_ORIGINAL => [100, 120, 140],
        ]);
        $swimdata = new Swimdata([
            Swimdata::STROKE => [20, 22, 24],
        ]);
        $settings = new ActivityView($translator, [
            'TRAINING_PLOT_PRECISION' => '200points',
            'TRAINING_PLOT_XAXIS_TIME' => 'true',
        ]);
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $chartData = new TrackChartData($translator);

            $collector = new DataCollector($trackdata, Trackdata::TEMPERATURE, $settings);
            $this->assertSame(DataCollector::X_AXIS_TIME, $collector->xAxis());
            $this->assertSame([[10000, 12.0], [20000, 12.0]], $chartData->points($collector));

            $collector = new DataCollectorForArray($trackdata, [10.0, 20.0, 30.0], activityView: $settings);
            $this->assertSame([[10000, 10.0], [20000, 20.0]], $chartData->points($collector));

            $collector = new DataCollectorForStrideLength($trackdata, $settings);
            $this->assertSame([[10000, 100.0], [20000, 100.0]], $chartData->points($collector));

            $collector = new DataCollectorWithRoute($trackdata, Route::ELEVATIONS_ORIGINAL, $route, $settings);
            $this->assertSame([[10000, 110.0], [20000, 140.0]], $chartData->points($collector));

            $collector = new DataCollectorWithSwimdata($trackdata, Swimdata::STROKE, $swimdata, $settings);
            $this->assertSame([[10000, 21.0], [20000, 24.0]], $chartData->points($collector));

            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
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
        ]);
        $route = new Route([
            Route::ELEVATIONS_ORIGINAL => [100, 120, 140],
        ]);
        $swimdata = new Swimdata([
            Swimdata::STROKE => [20, 22, 24],
        ]);
        $chartData = new TrackChartData($translator);

        foreach ([$time, $distance, $time] as $settings) {
            $collectors = [
                new DataCollector($trackdata, Trackdata::TEMPERATURE, $settings),
                new DataCollectorForArray($trackdata, [10.0, 20.0, 30.0], activityView: $settings),
                new DataCollectorForStrideLength($trackdata, $settings),
                new DataCollectorWithRoute($trackdata, Route::ELEVATIONS_ORIGINAL, $route, $settings),
                new DataCollectorWithSwimdata($trackdata, Swimdata::STROKE, $swimdata, $settings),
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
