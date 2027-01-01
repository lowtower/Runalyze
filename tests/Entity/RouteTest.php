<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Component\Map\ExplorerTiles;
use App\Entity\Route;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class RouteTest extends \PHPUnit\Framework\TestCase
{
    protected Route $Route;

    protected function setUp(): void
    {
        $this->Route = new Route();
    }

    public function testEmptyEntity(): void
    {
        $this->assertTrue($this->Route->isEmpty());
        $this->assertNull($this->Route->getGeohashes());
        $this->assertNull($this->Route->getElevations());
    }

    public function testThatLatitudesAndLongitudesMustBeOfSameSize(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->Route->setLatitudesAndLongitudes(
            [49.77, 49.78, 49.79],
            [7.69, 7.69]
        );
    }

    public function testLatitudesAndLongitudes(): void
    {
        $coordinates = [
            [49.778, 49.781, 49.783],
            [7.696, 7.694, 7.695],
        ];

        $this->Route->setLatitudesAndLongitudes($coordinates[0], $coordinates[1]);

        $this->assertEquals($coordinates, $this->Route->getLatitudesAndLongitudes());
        $this->assertEquals($coordinates[0], $this->Route->getLatitudes());
        $this->assertEquals($coordinates[1], $this->Route->getLongitudes());
    }

    public function testFlagForSynchronizedMinMax(): void
    {
        $this->assertTrue($this->Route->areMinMaxGeohashSynchronized());

        $this->Route->setGeohashes(['7zzzzzzzzzzz', 'u1xjnxhj49qr', 'u1xjnxhj49qr']);

        $this->assertFalse($this->Route->areMinMaxGeohashSynchronized());
    }

    public function testFlagForSynchronizedMinMaxWhenSettingLatitudesAndLongitudes(): void
    {
        $this->assertTrue($this->Route->areMinMaxGeohashSynchronized());

        $this->Route->setLatitudesAndLongitudes(
            [49.77, 49.78],
            [7.69, 7.69]
        );

        $this->assertFalse($this->Route->areMinMaxGeohashSynchronized());
    }

    public function testVisitedTilesFollowTheGeohashes(): void
    {
        $this->assertNull($this->Route->getTiles());

        $this->Route->setLatitudesAndLongitudes([52.5163, 0.0], [13.3777, 0.0])->synchronize();

        $this->assertSame(ExplorerTiles::visitedBy([52.5163], [13.3777]), $this->Route->getTiles());

        $this->Route->setGeohashes(null)->synchronize();

        $this->assertNull($this->Route->getTiles());
    }

    public function testCoordinatesAreEmptyWithoutGeohashes(): void
    {
        $this->assertSame([[], []], $this->Route->getLatitudesAndLongitudes());
        $this->assertSame([], $this->Route->getLatitudes());
        $this->assertSame([], $this->Route->getLongitudes());
    }

    public function testCorrectedElevationsTakePrecedenceAndPreserveMissingSamples(): void
    {
        $original = [100, 105.5, null, 110];
        $corrected = [101, null, 107.5, 111];

        $this->Route->setElevationsOriginal($original);

        $this->assertSame($original, $this->Route->getElevations());

        $this->Route->setElevationsCorrected($corrected);

        $this->assertSame($corrected, $this->Route->getElevations());
        $this->assertSame($original, $this->Route->getElevationsOriginal());

        $this->Route->setElevationsCorrected();

        $this->assertSame($original, $this->Route->getElevations());
    }
}
