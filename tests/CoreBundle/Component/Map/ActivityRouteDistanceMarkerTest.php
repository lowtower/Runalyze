<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Map;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityMapSettings;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class ActivityRouteDistanceMarkerTest extends TestCase
{
    #[DataProvider('distanceUnits')]
    public function testDistanceMarkersDisplaySplitAndCumulativeTimes(string $system, float $step, string $unit): void
    {
        $translator = new FakeTranslator();
        $route = new RouteSeries([
            RouteSeries::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg'],
        ]);
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [0, 300, 300],
            TrackSeries::DISTANCE => [0, $step, 2 * $step],
        ]);
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => $system,
            'activity-view.GMAP_PATH_PRECISION' => '1',
        ]);
        $settings = ActivityMapSettings::fromConfiguration($configuration);

        $activity = new ActivityRoute('test', $route, $translator, $settings, $trackdata);
        $data = $activity->data();
        $factor = $settings->distanceUnit->distanceToPreferredUnitFactor();

        $this->assertSame(0, $data['id']);
        $this->assertSame(['distance', 'distance', 'start', 'end'], array_column(array_column($data['markers'], 'icon'), 'type'));
        $this->assertSame([
            'type' => 'distance',
            'distance' => 1,
        ], $data['markers'][0]['icon']);
        $this->assertSame([
            'type' => 'distance',
            'distance' => 2,
        ], $data['markers'][1]['icon']);
        $this->assertSame('<strong>1. ' . $unit . '</strong> in 5:00<br><strong>Time:</strong> 5:00', $data['markers'][0]['tooltip']);
        $this->assertSame('<strong>2. ' . $unit . '</strong> in -:--<br><strong>Time:</strong> 5:00', $data['markers'][1]['tooltip']);
        $this->assertSame($data['segments'][0][0], $data['markers'][2]['position']);
        $this->assertSame([
            [
                'kind' => 'distance',
                'multiplier' => $factor,
                'unit' => $unit,
            ],
            [
                'kind' => 'elapsed-time',
            ],
        ], $data['segmentsInfoFormatters'] ?? null);
        $this->assertSame([
            'options' => [
                'color' => '#FF5500',
            ],
        ], $data['routeOptions']);
    }

    public function testExplicitRouteSettingsAndDistanceMarkersAreAccountSpecific(): void
    {
        $translator = new FakeTranslator();
        $route = new RouteSeries([
            RouteSeries::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg'],
        ]);
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [0, 300, 600],
            TrackSeries::DISTANCE => [0.0, 1.0, 2.0],
        ]);
        $metric = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::METRIC,
            'activity-view.GMAP_PATH_PRECISION' => '1',
            'activity-view.GMAP_PATH_BREAK' => 'no',
        ]);
        $imperial = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
            'activity-view.GMAP_PATH_PRECISION' => '2',
            'activity-view.GMAP_PATH_BREAK' => 'no',
        ]);

        $metricData = new ActivityRoute('test', $route, $translator, ActivityMapSettings::fromConfiguration($metric), $trackdata)->data();
        $imperialData = new ActivityRoute('test', $route, $translator, ActivityMapSettings::fromConfiguration($imperial), $trackdata)->data();

        $this->assertCount(3, $metricData['segments'][0]);
        $this->assertCount(2, $imperialData['segments'][0]);
        $this->assertSame(['distance', 'distance', 'start', 'end'], array_column(array_column($metricData['markers'], 'icon'), 'type'));
        $this->assertSame(['distance', 'start', 'end'], array_column(array_column($imperialData['markers'], 'icon'), 'type'));
        $this->assertSame('km', $metricData['segmentsInfoFormatters'][0]['unit'] ?? null);
        $this->assertSame('mi', $imperialData['segmentsInfoFormatters'][0]['unit'] ?? null);
        $this->assertStringContainsString('1. mi', $imperialData['markers'][0]['tooltip']);
        $this->assertStringContainsString('mi', $imperialData['markers'][2]['tooltip']);
        $this->assertSame($metricData, new ActivityRoute('test', $route, $translator, ActivityMapSettings::fromConfiguration($metric), $trackdata)->data());
    }

    public function testRouteBreakPreferenceControlsSegmentationWithoutChangingSamples(): void
    {
        $translator = new FakeTranslator();
        $route = new RouteSeries([
            RouteSeries::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg'],
        ]);
        $trackdata = new TrackSeries([
            TrackSeries::TIME => [0, 300, 600],
            TrackSeries::DISTANCE => [0.0, 1.0, 2.0],
        ]);
        $continuous = new RunalyzeConfigurationList($translator, [
            'activity-view.GMAP_PATH_PRECISION' => '1',
            'activity-view.GMAP_PATH_BREAK' => 'no',
        ]);
        $segmented = new RunalyzeConfigurationList($translator, [
            'activity-view.GMAP_PATH_PRECISION' => '1',
            'activity-view.GMAP_PATH_BREAK' => '15',
        ]);

        $continuousData = new ActivityRoute('test', $route, $translator, ActivityMapSettings::fromConfiguration($continuous), $trackdata)->data();
        $segmentedData = new ActivityRoute('test', $route, $translator, ActivityMapSettings::fromConfiguration($segmented), $trackdata)->data();

        $this->assertCount(1, $continuousData['segments']);
        $this->assertCount(3, $segmentedData['segments']);
        $this->assertSame($continuousData['segments'][0], array_merge(...$segmentedData['segments']));
        $this->assertArrayHasKey('segmentsInfo', $continuousData);
        $this->assertArrayHasKey('segmentsInfo', $segmentedData);
        $this->assertSame($continuousData['segmentsInfo'][0], array_merge(...$segmentedData['segmentsInfo']));
        $this->assertSame($continuousData['markers'], $segmentedData['markers']);
        $this->assertSame($continuousData, new ActivityRoute('test', $route, $translator, ActivityMapSettings::fromConfiguration($continuous), $trackdata)->data());
    }

    public function testRouteWithoutPositionDataIsRejected(): void
    {
        $translator = new FakeTranslator();
        $settings = ActivityMapSettings::fromConfiguration(new RunalyzeConfigurationList($translator));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Route needs position data.');

        new ActivityRoute('test', new RouteSeries(), $translator, $settings);
    }

    /**
     * @return iterable<string, array{string, float, string}>
     */
    public static function distanceUnits(): iterable
    {
        yield 'metric' => [DistanceUnitSystem::METRIC, 1.0, 'km'];
        yield 'imperial' => [DistanceUnitSystem::IMPERIAL, 1.61, 'mi'];
    }
}
