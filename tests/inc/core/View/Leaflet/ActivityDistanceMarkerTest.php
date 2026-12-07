<?php

declare(strict_types=1);

namespace Runalyze\View\Leaflet;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Configuration;
use Runalyze\Model\Route\Entity as RouteEntity;
use Runalyze\Model\Trackdata\Entity;
use Runalyze\Parameter\Application\DistanceUnitSystem;

#[Group('default')]
final class ActivityDistanceMarkerTest extends TestCase
{
    #[DataProvider('distanceUnits')]
    public function testDistanceMarkersDisplaySplitAndCumulativeTimes(string $system, float $step, string $unit): void
    {
        $route = new RouteEntity([
            RouteEntity::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg'],
        ]);
        $trackdata = new Entity([
            Entity::TIME => [0, 300, 300],
            Entity::DISTANCE => [0, $step, 2 * $step],
        ]);
        $distanceUnitSystem = Configuration::General()->distanceUnitSystem();
        $precision = Configuration::ActivityView()->routePrecision();
        $previousSystem = $distanceUnitSystem->valueAsString();
        $previousPrecision = $precision->valueAsString();

        try {
            $distanceUnitSystem->set($system);
            $precision->set('1');
            $activity = new Activity('test', $route, $trackdata);
            $js = $activity->js();
            $data = $activity->data();
            $factor = $distanceUnitSystem->distanceToPreferredUnitFactor();
        } finally {
            $distanceUnitSystem->set($previousSystem);
            $precision->set($previousPrecision);
        }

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
        ], $data['segmentsInfoFormatters']);
        $this->assertSame([
            'options' => [
                'color' => '#FF5500',
            ],
        ], $data['routeOptions']);
        $this->assertStringContainsString((string) json_encode('<strong>1. ' . $unit . '</strong> in 5:00<br><strong>Time:</strong> 5:00'), $js);
        $this->assertStringContainsString((string) json_encode('<strong>2. ' . $unit . '</strong> in -:--<br><strong>Time:</strong> 5:00'), $js);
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
