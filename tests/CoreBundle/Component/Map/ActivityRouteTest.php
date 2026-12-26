<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Map;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\Pause;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityMapSettings;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class ActivityRouteTest extends TestCase
{
    public function testThatMapWorksWithPausesButWithoutTimeArray(): void
    {
        $translator = new FakeTranslator();
        $settings = ActivityMapSettings::fromConfiguration(new RunalyzeConfigurationList($translator));
        $route = new RouteSeries([
            RouteSeries::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg'],
        ]);
        $trackdata = new TrackSeries([
            TrackSeries::DISTANCE => [0, 1, 2],
            TrackSeries::TIME => [],
        ]);
        $trackdata->pauses()->add(new Pause(123, 10));

        $activity = new ActivityRoute('test', $route, $translator, $settings, $trackdata);

        $this->assertFalse($activity->isEmpty());
        $data = $activity->data();
        $this->assertSame(['start', 'end'], array_column(array_column($data['markers'], 'icon'), 'type'));
        $this->assertArrayNotHasKey('segmentsInfo', $data);
    }

    public function testMapUsesTheProvidedTranslator(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'activity-view.GMAP_PATH_PRECISION' => '1',
            'activity-view.GMAP_PATH_BREAK' => 'no',
        ]);
        $route = new RouteSeries([
            RouteSeries::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg'],
        ]);
        $settings = ActivityMapSettings::fromConfiguration($configuration);
        $expected = new ActivityRoute('test', $route, $translator, $settings)->data();
        $activity = new ActivityRoute('test', $route, $translator, $settings);

        $this->assertFalse($activity->isEmpty());
        $this->assertSame($expected, $activity->data());
    }

    public function testPauseBetweenTwoStepsIsMarkedAtItsExactPosition(): void
    {
        $translator = new FakeTranslator();
        $settings = ActivityMapSettings::fromConfiguration(new RunalyzeConfigurationList($translator, [
            'activity-view.GMAP_PATH_PRECISION' => '5',
        ]));
        $route = new RouteSeries([
            RouteSeries::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg', 'u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg', 'u0v90mey4wr9', 'u0v90rp9092c'],
        ]);
        $trackdata = new TrackSeries([
            TrackSeries::DISTANCE => [0.0, 0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 0.7],
            TrackSeries::TIME => [0, 30, 60, 90, 120, 150, 180, 210],
        ]);
        $trackdata->pauses()->add(new Pause(80, 10));

        $data = new ActivityRoute('test', $route, $translator, $settings, $trackdata)->data();

        $this->assertSame(['pause', 'start', 'end'], array_column(array_column($data['markers'], 'icon'), 'type'));
        $this->assertStringContainsString('<strong>Time:</strong> 1:30', $data['markers'][0]['tooltip']);
        $this->assertEquals([
            [[0.0, 0], [0.3, 90]],
            [[0.4, 120]],
        ], $data['segmentsInfo'] ?? null);
    }

    public function testRouteWithoutPositionDataIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Route needs position data.');

        $translator = new FakeTranslator();
        $settings = ActivityMapSettings::fromConfiguration(new RunalyzeConfigurationList($translator));

        new ActivityRoute('test', new RouteSeries(), $translator, $settings);
    }

    public function testRouteWithoutValidPositionHasNoMarkers(): void
    {
        $translator = new FakeTranslator();
        $settings = ActivityMapSettings::fromConfiguration(new RunalyzeConfigurationList($translator));
        $route = RouteSeries::fromDatabase([
            RouteSeries::GEOHASHES => '0|0|0',
        ]);

        $activity = new ActivityRoute('test', $route, $translator, $settings);

        $this->assertTrue($activity->isEmpty());
        $this->assertSame([], $activity->data()['markers']);
    }
}
