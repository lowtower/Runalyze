<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Data;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;

final class RouteSeriesTest extends \PHPUnit\Framework\TestCase
{
    protected function simpleObject(): RouteSeries
    {
        return new RouteSeries([
            RouteSeries::NAME => 'Test route',
            RouteSeries::CITIES => 'City A - City B',
            RouteSeries::DISTANCE => 3.14,
            RouteSeries::ELEVATION => 20,
            RouteSeries::ELEVATION_UP => 20,
            RouteSeries::ELEVATION_DOWN => 15,
            RouteSeries::GEOHASHES => ['u1xjhpfe7yvs', 'u1xjhzdtjx62'],
            RouteSeries::ELEVATIONS_ORIGINAL => [195, 210],
            RouteSeries::ELEVATIONS_CORRECTED => [200, 220],
            RouteSeries::ELEVATIONS_SOURCE => 'unknown',
            RouteSeries::IN_ROUTENET => 1,
        ]);
    }

    public function testEmptyObject(): void
    {
        $T = new RouteSeries();

        $this->assertFalse($T->hasPositionData());
        $this->assertFalse($T->has(RouteSeries::NAME));
        $this->assertFalse($T->has(RouteSeries::DISTANCE));
    }

    public function testSimpleObject(): void
    {
        $T = $this->simpleObject();

        $this->assertSame('Test route', $T->name());
        $this->assertEquals(['City A', 'City B'], explode(' - ', (string) $T->get(RouteSeries::CITIES)));
        $this->assertEqualsWithDelta(3.14, $T->get(RouteSeries::DISTANCE), PHP_FLOAT_EPSILON);
        $this->assertSame(20, $T->elevation());
        $this->assertSame(20, $T->elevationUp());
        $this->assertSame(15, $T->elevationDown());
        $this->assertEquals(['u1xjhpfe7yvs', 'u1xjhzdtjx62'], $T->get(RouteSeries::GEOHASHES));
        $this->assertEquals([195, 210], $T->elevationsOriginal());
        $this->assertEquals([200, 220], $T->elevationsCorrected());
        $this->assertEquals('unknown', $T->get(RouteSeries::ELEVATIONS_SOURCE));
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1172
     */
    public function testPossibilityOfTooLargeCorrectedElevations(): void
    {
        $Object = new RouteSeries([
            RouteSeries::GEOHASHES => ['u1xjhxf507s1', 'u1xjhxf6b7s9', 'u1xjhxfd8jyw', 'u1xjhxfdx0cw', 'u1xjhxffrhw4', 'u1xjhxg4r0du', 'u1xjhxg6p6bq', 'u1xjhxgdn0fk', 'u1xjhxgcvgh0', 'u1xjhxu1tytn', 'u1xjhxu3s0j8'],
            RouteSeries::ELEVATIONS_ORIGINAL => [240, 238, 240, 238, 238, 237, 236, 237, 240, 248, 259],
            RouteSeries::ELEVATIONS_CORRECTED => [240, 240, 240, 240, 240, 237, 237, 237, 237, 237, 259, 259, 259, 259, 259],
        ]);

        $this->assertSame(11, $Object->num());
        $this->assertCount(11, $Object->elevationsCorrected());
    }

    public function testUnknownSourcesAreEmptyStrings(): void
    {
        $route = new RouteSeries();

        $this->assertSame('', $route->name());
        $this->assertSame('', $route->elevationsSource());
        $this->assertSame('', $route->altitudeBarometric());
    }
}
