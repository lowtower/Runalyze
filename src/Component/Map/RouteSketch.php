<?php

declare(strict_types=1);

namespace App\Component\Map;

use League\Geotools\Geohash\Geohash;
use Twig\Attribute\AsTwigFunction;

/**
 * Outline of a route as SVG path without a map.
 */
final class RouteSketch
{
    public const int SIZE = 100;

    private const int MAX_POINTS = 80;

    private const string EMPTY_GEOHASH = '7zzzzzzzzzzz';

    /**
     * @param list<string>|null $geohashes
     * @return ?string null if the route has no extent
     */
    #[AsTwigFunction(name: 'route_sketch')]
    public static function path(?array $geohashes): ?string
    {
        $geohashes = array_values(array_filter($geohashes ?? [], static fn (string $geohash): bool => $geohash !== '' && $geohash !== self::EMPTY_GEOHASH));
        $points = self::project(self::sample($geohashes));

        if ($points === []) {
            return null;
        }

        $x = array_column($points, 0);
        $y = array_column($points, 1);
        $extent = max(max($x) - min($x), max($y) - min($y));

        if ($extent <= 0.0) {
            return null;
        }

        $scale = self::SIZE / $extent;
        $offsetX = (self::SIZE - $scale * (max($x) - min($x))) / 2;
        $offsetY = (self::SIZE - $scale * (max($y) - min($y))) / 2;

        return 'M' . implode('L', array_map(
            static fn (array $point): string => sprintf(
                '%.1F %.1F',
                $offsetX + $scale * ($point[0] - min($x)),
                $offsetY + $scale * (max($y) - $point[1])
            ),
            $points
        ));
    }

    /**
     * @param list<string> $geohashes
     * @return list<string>
     */
    private static function sample(array $geohashes): array
    {
        $last = count($geohashes) - 1;

        if ($last < self::MAX_POINTS) {
            return $geohashes;
        }

        return array_map(
            static fn (int $index): string => $geohashes[intdiv($index * $last, self::MAX_POINTS - 1)],
            range(0, self::MAX_POINTS - 1)
        );
    }

    /**
     * @param list<string> $geohashes
     * @return list<array{float, float}>
     */
    private static function project(array $geohashes): array
    {
        $points = [];
        $widthFactor = null;

        foreach ($geohashes as $geohash) {
            /** @var Geohash $decoded */
            $decoded = new Geohash()->decode($geohash);
            $latitude = (float) $decoded->getCoordinate()->getLatitude();
            $widthFactor ??= cos(deg2rad($latitude));
            $points[] = [$widthFactor * (float) $decoded->getCoordinate()->getLongitude(), $latitude];
        }

        return $points;
    }
}
