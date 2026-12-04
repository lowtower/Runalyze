<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity\Collector;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollectorForArray;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollectorForStrideLength;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollectorWithRoute;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollectorWithSwimdata;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackChartData;
use Runalyze\Configuration;
use Runalyze\Model\Route\Entity as Route;
use Runalyze\Model\Swimdata\Entity as Swimdata;
use Runalyze\Model\Trackdata\Entity as Trackdata;

#[Group('default')]
final class DataCollectorTest extends TestCase
{
    public function testRejectsUnavailableTrackMeasurement(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Trackdata has no data for "temperature".');

        new DataCollector(new Trackdata(), Trackdata::TEMPERATURE);
    }

    public function testRejectsUnavailableCadenceForStrideLength(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Trackdata has no data for "cadence".');

        new DataCollectorForStrideLength(new Trackdata());
    }

    public function testRejectsUnavailableRouteMeasurement(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DataCollectorWithRoute(new Trackdata(), Route::ELEVATIONS_ORIGINAL, new Route());
    }

    public function testRejectsUnavailableSwimmingMeasurement(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DataCollectorWithSwimdata(new Trackdata(), Swimdata::STROKE, new Swimdata());
    }

    public function testRejectsMismatchedArraySize(): void
    {
        $trackdata = new Trackdata([
            Trackdata::TIME => [0, 10],
            Trackdata::DISTANCE => [0.0, 0.125],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Provided data must be of same size as trackdata.');

        new DataCollectorForArray($trackdata, [10.0]);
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

            $collector = new DataCollectorForArray($trackdata, [10.0, 20.0, 30.0], $interpolate);

            $this->assertSame(DataCollector::X_AXIS_TIME, $collector->xAxis());
            $this->assertSame($expected, new TrackChartData(new \Runalyze\Tests\Fake\FakeTranslator())->points($collector));
        } finally {
            $precision->setFromString($previousPrecision);
            $configuration->setValues([
                'TRAINING_PLOT_XAXIS_TIME' => $previousTimeAxis ? 'true' : 'false',
            ]);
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
