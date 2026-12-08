<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Map;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Map\Route;

#[Group('default')]
final class RouteTest extends TestCase
{
    public function testStructuredDataKeepsSegmentsMarkersAndOptions(): void
    {
        $route = new Route('42');
        $this->assertTrue($route->isEmpty());
        $route->addSegment([]);
        $this->assertTrue($route->isEmpty());
        $route->addSegment([[50.0, 8.0], [50.1, 8.1]], [[0.0, 0], [1.0, 300]]);
        $route->addOption('autofit', false);
        $route->addMarker(50.0, 8.0, $route->startIcon(), '<strong>Start</strong>');
        $route->addMarkerGeohash('7zzzzzzzzzzz', $route->pauseIcon());

        $this->assertFalse($route->isEmpty());
        $this->assertSame([
            'id' => 42,
            'segments' => [[[50.0, 8.0], [50.1, 8.1]]],
            'markers' => [
                [
                    'position' => [50.0, 8.0],
                    'icon' => [
                        'type' => 'start',
                    ],
                    'tooltip' => '<strong>Start</strong>',
                ],
            ],
            'routeOptions' => [
                'autofit' => false,
            ],
            'segmentsInfoLabels' => [],
            'segmentsInfo' => [[[0.0, 0], [1.0, 300]]],
            'segmentsInfoFormatters' => [],
        ], $route->data());
    }

    public function testPartialSegmentInformationIsOmitted(): void
    {
        $route = new Route('42');
        $route->addSegment([[50.0, 8.0]], [[0.0, 0]]);
        $route->addSegment([[50.1, 8.1]]);

        $data = $route->data();
        $this->assertCount(2, $data['segments']);
        $this->assertArrayNotHasKey('segmentsInfo', $data);
        $this->assertArrayNotHasKey('segmentsInfoLabels', $data);
        $this->assertArrayNotHasKey('segmentsInfoFormatters', $data);
    }

    public function testMarkerDescriptorsPreserveCoordinatesAndTooltips(): void
    {
        $route = new Route('42');
        $route->addMarker(50.0, 8.0, $route->distIcon(2), 'Second kilometer');
        $route->addMarker(50.1, 8.1, $route->pauseIcon());
        $route->addMarker(50.2, 8.2, $route->endIcon());

        $this->assertSame([
            [
                'position' => [50.0, 8.0],
                'icon' => [
                    'type' => 'distance',
                    'distance' => 2,
                ],
                'tooltip' => 'Second kilometer',
            ],
            [
                'position' => [50.1, 8.1],
                'icon' => [
                    'type' => 'pause',
                ],
                'tooltip' => '',
            ],
            [
                'position' => [50.2, 8.2],
                'icon' => [
                    'type' => 'end',
                ],
                'tooltip' => '',
            ],
        ], $route->data()['markers']);
    }
}
