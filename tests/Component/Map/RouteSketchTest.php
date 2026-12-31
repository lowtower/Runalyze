<?php

declare(strict_types=1);

namespace App\Tests\Component\Map;

use App\Component\Map\RouteSketch;
use League\Geotools\Coordinate\Coordinate;
use League\Geotools\Geohash\Geohash;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RouteSketchTest extends TestCase
{
    private const string UNKNOWN_POSITION = '7zzzzzzzzzzz';

    /**
     * @param list<array{float, float}> $coordinates
     * @return list<string>
     */
    private function geohashes(array $coordinates): array
    {
        return array_map(static function (array $coordinate): string {
            /** @var Geohash $geohash */
            $geohash = new Geohash()->encode(new Coordinate($coordinate), 12);

            return $geohash->getGeohash();
        }, $coordinates);
    }

    public function testNorthIsAtTheTopAndTheRouteIsCentered(): void
    {
        $this->assertSame(
            'M25.0 100.0L25.0 0.0L75.0 0.0',
            RouteSketch::path($this->geohashes([[60.0, 10.0], [60.001, 10.0], [60.001, 10.001]]))
        );
    }

    public function testUnknownPositionsAreLeftOut(): void
    {
        [$start, $end] = $this->geohashes([[0.0, 10.0], [0.0, 10.1]]);

        $this->assertSame(
            'M0.0 50.0L100.0 50.0',
            RouteSketch::path([self::UNKNOWN_POSITION, $start, '', self::UNKNOWN_POSITION, $end])
        );
    }

    public function testALongRouteIsReducedAndKeepsItsStartAndEnd(): void
    {
        $path = (string) RouteSketch::path($this->geohashes(array_map(
            static fn (int $index): array => [0.0, 10.0 + $index / 1000],
            range(0, 999)
        )));

        $this->assertStringStartsWith('M0.0 50.0L', $path);
        $this->assertStringEndsWith('L100.0 50.0', $path);
        $this->assertSame(79, substr_count($path, 'L'));
    }

    /**
     * @param list<string>|null $geohashes
     */
    #[TestWith([null])]
    #[TestWith([[]])]
    #[TestWith([[self::UNKNOWN_POSITION, self::UNKNOWN_POSITION]])]
    #[TestWith([['u33dc0cpke7v', 'u33dc0cpke7v']])]
    public function testARouteWithoutExtentHasNoSketch(?array $geohashes): void
    {
        $this->assertNull(RouteSketch::path($geohashes));
    }
}
