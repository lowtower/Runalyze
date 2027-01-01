<?php

declare(strict_types=1);

namespace App\Component\Map;

use League\Geotools\Geohash\Geohash;
use Twig\Attribute\AsTwigFunction;

/**
 * Outline of routes as SVG paths without a map.
 */
final class RouteSketch
{
    public const int SIZE = 100;

    private const int MAX_POINTS = 80;

    /**
     * The largest route of a shared sketch has at least half of its size.
     */
    private const float MAX_ENLARGEMENT = 2.0;

    private const string EMPTY_GEOHASH = '7zzzzzzzzzzz';

    /**
     * @param list<string>|null $geohashes
     * @return ?string null if the route has no extent
     */
    #[AsTwigFunction(name: 'route_sketch')]
    public static function path(?array $geohashes): ?string
    {
        return self::groupedPaths([$geohashes])[0][0];
    }

    /**
     * Routes of the same area share a sketch with one scale. A route that is too far away from the others,
     * e.g. of a virtual activity, has its own sketch.
     *
     * @param list<list<string>|null> $routes
     * @return list<non-empty-array<int, ?string>> paths by the index of their route, null if the route has no extent
     */
    #[AsTwigFunction(name: 'route_sketches')]
    public static function groupedPaths(array $routes): array
    {
        $groups = [];

        foreach ($routes as $index => $geohashes) {
            $coordinates = self::coordinates($geohashes ?? []);

            if (self::extent($coordinates) <= 0.0) {
                $groups[] = [
                    $index => null,
                ];

                continue;
            }

            $key = array_find_key($groups, static fn (array $group): bool => self::isSameArea($group, $coordinates));

            if ($key === null) {
                $groups[] = [
                    $index => $coordinates,
                ];
            } else {
                $groups[$key][$index] = $coordinates;
            }
        }

        return array_values(array_map(self::paths(...), $groups));
    }

    /**
     * @param non-empty-array<int, list<array{float, float}>|null> $group
     * @param list<array{float, float}> $route
     */
    private static function isSameArea(array $group, array $route): bool
    {
        $routes = array_filter([...$group, $route]);

        return count($routes) > 1 && self::extent(array_merge(...$routes)) <= self::MAX_ENLARGEMENT * max(array_map(self::extent(...), $routes));
    }

    /**
     * @param non-empty-array<int, list<array{float, float}>|null> $group
     * @return non-empty-array<int, ?string>
     */
    private static function paths(array $group): array
    {
        $points = self::project(array_merge(...array_values(array_filter($group))));

        if ($points === []) {
            return array_map(static fn (): null => null, $group);
        }

        $x = array_column($points, 0);
        $y = array_column($points, 1);
        $scale = self::SIZE / max(max($x) - min($x), max($y) - min($y));
        $offsetX = (self::SIZE - $scale * (max($x) - min($x))) / 2;
        $offsetY = (self::SIZE - $scale * (max($y) - min($y))) / 2;
        $paths = [];

        foreach ($group as $index => $route) {
            $paths[$index] = 'M' . implode('L', array_map(
                static fn (array $point): string => sprintf(
                    '%.1F %.1F',
                    $offsetX + $scale * ($point[0] - min($x)),
                    $offsetY + $scale * (max($y) - $point[1])
                ),
                array_splice($points, 0, count($route ?? []))
            ));
        }

        return $paths;
    }

    /**
     * @param list<array{float, float}> $coordinates
     */
    private static function extent(array $coordinates): float
    {
        $points = self::project($coordinates);

        if ($points === []) {
            return 0.0;
        }

        $x = array_column($points, 0);
        $y = array_column($points, 1);

        return max(max($x) - min($x), max($y) - min($y));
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
     * @return list<array{float, float}> latitude and longitude
     */
    private static function coordinates(array $geohashes): array
    {
        $geohashes = array_values(array_filter($geohashes, static fn (string $geohash): bool => $geohash !== '' && $geohash !== self::EMPTY_GEOHASH));

        return array_map(static function (string $geohash): array {
            /** @var Geohash $decoded */
            $decoded = new Geohash()->decode($geohash);

            return [(float) $decoded->getCoordinate()->getLatitude(), (float) $decoded->getCoordinate()->getLongitude()];
        }, self::sample($geohashes));
    }

    /**
     * @param list<array{float, float}> $coordinates
     * @return list<array{float, float}>
     */
    private static function project(array $coordinates): array
    {
        $widthFactor = cos(deg2rad($coordinates[0][0] ?? 0.0));

        return array_map(static fn (array $coordinate): array => [$widthFactor * $coordinate[1], $coordinate[0]], $coordinates);
    }
}
