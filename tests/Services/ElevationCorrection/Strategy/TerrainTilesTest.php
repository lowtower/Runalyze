<?php

declare(strict_types=1);

namespace App\Tests\Services\ElevationCorrection\Strategy;

use App\Services\ElevationCorrection\Exception\NoResponseException;
use App\Services\ElevationCorrection\Exception\TileNotAvailableException;
use App\Services\ElevationCorrection\Strategy\TerrainTiles;
use InvalidArgumentException;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Exception\IOException;
use Throwable;
use Tito10047\HgtReader\DataSource\MemoryDataSource;
use Tito10047\HgtReader\Resolution;
use Tito10047\HgtReader\TileProvider\TileProviderInterface;

#[Group('default')]
final class TerrainTilesTest extends TestCase
{
    private const int ROWS = 1200;

    private TestHandler $logs;

    protected function setUp(): void
    {
        $this->logs = new TestHandler();
    }

    private function terrainTiles(TileProviderInterface $tileProvider, int $pointsToGroup = 1): TerrainTiles
    {
        return new TerrainTiles($tileProvider, new Logger('external_services', [$this->logs]), $pointsToGroup);
    }

    /**
     * The elevation rises evenly from the south to the north.
     */
    private function slope(int $south, int $north): TileProviderInterface
    {
        $columns = Resolution::Arc3->getMeasurementsPerDegree();
        $tile = '';

        for ($row = self::ROWS; $row >= 0; $row--) {
            $tile .= str_repeat(pack('n', $south + intdiv(($north - $south) * $row, self::ROWS)), $columns);
        }

        $provider = $this->createStub(TileProviderInterface::class);
        $provider->method('getTileSource')
            ->willReturnCallback(static fn (): MemoryDataSource => new MemoryDataSource($tile));

        return $provider;
    }

    public function testElevationsAreInterpolatedBetweenTheRows(): void
    {
        $this->assertSame(
            [0, 300, 605, 1200],
            $this->terrainTiles($this->slope(0, 12000))->loadAltitudeData([49.0, 49.025, 49.0504, 49.1], [7.5, 7.5, 7.5, 7.5])
        );
    }

    public function testRouteAcrossTheEquatorAndTheMeridianUsesAllTiles(): void
    {
        $this->assertSame(
            [900, 300, 900, 300],
            $this->terrainTiles($this->slope(0, 1200))->loadAltitudeData([-0.25, 0.25, -0.25, 0.25], [-0.5, -0.5, 0.5, 0.5])
        );
    }

    public function testPointsOfAGroupGetTheSameElevation(): void
    {
        $this->assertSame(
            [100, 100, 300, 300, 500],
            $this->terrainTiles($this->slope(0, 1000), 2)->loadAltitudeData([49.1, 49.2, 49.3, 49.4, 49.5], array_fill(0, 5, 7.5))
        );
    }

    public function testPointsWithoutPositionGetTheElevationOfTheirNeighbour(): void
    {
        $this->assertSame(
            [250, 250, 250, 500],
            $this->terrainTiles($this->slope(0, 1000))->loadAltitudeData([0.0, 49.25, 0.0, 49.5], [0.0, 7.5, 0.0, 7.5])
        );
    }

    public function testDepthOfTheSeaIsNotUsedAsElevation(): void
    {
        $this->assertSame(
            [50, 50, -5],
            $this->terrainTiles($this->slope(-100, 100))->loadAltitudeData([53.75, 53.25, 53.475], [8.5, 8.5, 8.5])
        );
    }

    public function testRouteOnTheSeaHasNoElevation(): void
    {
        $terrainTiles = $this->terrainTiles($this->slope(-200, -100));

        $this->assertNull($terrainTiles->loadAltitudeData([54.5, 54.6], [3.5, 3.5]));
        $this->assertNotInstanceOf(Throwable::class, $terrainTiles->getLastException());
    }

    /**
     * @return iterable<string, array{Throwable, bool}>
     */
    public static function provideFailures(): iterable
    {
        yield 'missing tile' => [new TileNotAvailableException(), false];
        yield 'failed download' => [new NoResponseException(), true];
        yield 'directory without write permission' => [new IOException('Failed to write'), true];
        yield 'damaged file' => [new InvalidArgumentException(), true];
    }

    #[DataProvider('provideFailures')]
    public function testUnavailableTileIsStoredAsLastExceptionUntilTheNextRoute(Throwable $failure, bool $isLogged): void
    {
        $provider = $this->createMock(TileProviderInterface::class);
        $provider->expects($this->exactly(2))
            ->method('getTileSource')
            ->willReturnOnConsecutiveCalls(
                $this->throwException($failure),
                new MemoryDataSource(str_repeat(pack('n', 239), Resolution::Arc3->getMeasurementsPerDegree() ** 2))
            );
        $terrainTiles = $this->terrainTiles($provider);
        $altitudes = [];
        $exceptions = [];

        for ($route = 0; $route < 2; $route++) {
            $altitudes[] = $terrainTiles->loadAltitudeData([49.44, 49.45], [7.76, 7.77]);
            $exceptions[] = $terrainTiles->getLastException();
        }

        $this->assertSame([null, [239, 239]], $altitudes);
        $this->assertSame([$failure, null], $exceptions);
        $this->assertSame($isLogged, $this->logs->hasWarningRecords());
    }
}
