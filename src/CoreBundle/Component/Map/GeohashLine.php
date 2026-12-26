<?php

namespace Runalyze\Bundle\CoreBundle\Component\Map;

use League\Geotools\Coordinate\Coordinate;
use League\Geotools\Geohash\Geohash;

final class GeohashLine
{
    /**
     * @param array<int, string> $geolineHashes
     * @return list<string>
     */
    public static function extend(array $geolineHashes): array
    {
        $geohashes = [];

        foreach ($geolineHashes as $hash) {
            if (empty($hash)) {
                $geohashes[] = end($geohashes) ?: '7zzzzzzzzzzz';
            } else {
                $geohashes[] = substr((string) end($geohashes), 0, 12 - strlen($hash)) . $hash;
            }
        }

        return $geohashes;
    }

    /**
     * @param array<int, string> $geolineHashes
     * @return list<string>
     */
    public static function shorten(array $geolineHashes): array
    {
        $last = '';
        $newgeoline = [];

        foreach ($geolineHashes as $hash) {
            if ($last == $hash) {
                $newgeoline[] = '';
            } elseif ($newgeoline === []) {
                $newgeoline[] = $hash;
            } else {
                $newgeoline[] = substr($hash, strspn($last ^ $hash, "\0"));
            }

            $last = $hash;
        }

        return $newgeoline;
    }

    /**
     * @param array<int, string> $geohashes
     */
    public static function findFirstNonNullGeohash(array $geohashes, int $precision): ?string
    {
        /** @var Geohash $nullGeohashObj */
        $nullGeohashObj = new Geohash()->encode(new Coordinate([0.0, 0.0]), $precision);
        $nullGeohash = $nullGeohashObj->getGeohash();

        foreach ($geohashes as $geohash) {
            $geohash = substr($geohash, 0, $precision);

            if ($geohash != $nullGeohash) {
                return $geohash;
            }
        }

        return null;
    }
}
