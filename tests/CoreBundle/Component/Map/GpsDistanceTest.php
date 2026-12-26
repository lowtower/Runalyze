<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Map;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Map\GpsDistance;

#[Group('default')]
final class GpsDistanceTest extends TestCase
{
    #[TestWith([49.0, 7.0, 49.0, 7.0, 0.0])]
    #[TestWith([49.0, 7.0, 50.0, 7.0, 111.19])]
    #[TestWith([49.0, 7.0, 49.0, 8.0, 72.94])]
    #[TestWith([0.0, 179.5, 0.0, -179.5, 111.19])]
    public function testDistanceBetweenTwoPositions(float $lat1, float $lon1, float $lat2, float $lon2, float $kilometers): void
    {
        $this->assertEqualsWithDelta($kilometers, GpsDistance::between($lat1, $lon1, $lat2, $lon2), 0.01);
    }

    public function testIdenticalPositionsHaveNoDistanceDespiteRoundingErrors(): void
    {
        for ($latitude = -89.95; $latitude < 90.0; $latitude += 0.1) {
            $this->assertEqualsWithDelta(0.0, GpsDistance::between($latitude, 7.5, $latitude, 7.5), 0.001);
        }
    }
}
