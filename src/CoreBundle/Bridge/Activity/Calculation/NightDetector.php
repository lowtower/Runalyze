<?php

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use League\Geotools\Coordinate\CoordinateInterface;
use League\Geotools\Geohash\Geohash;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Training;

class NightDetector
{
    public function isActivityAtNight(Training $activity): ?bool
    {
        $route = $activity->getRoute();

        if (! $route instanceof Route || ! $route->hasGeohashes()) {
            return null;
        }

        $startpoint = $route->getStartpoint();
        if ($startpoint === null || $startpoint === '') {
            return null;
        }

        return self::atMidpoint($activity->getTime(), 0.5 * ($activity->getS() ?? 0.0), $startpoint);
    }

    public static function atMidpoint(int $localTime, float $halfDuration, string $startpoint): bool
    {
        /** @var Geohash $geohash */
        $geohash = new Geohash()->decode($startpoint);
        $timestamp = new LocalTime($localTime)->toServerTimestamp();

        return self::atCoordinate((int) ($timestamp + $halfDuration), $geohash->getCoordinate());
    }

    public static function atCoordinate(int $timestamp, CoordinateInterface $coordinate): bool
    {
        $sunInfo = date_sun_info($timestamp, (float) $coordinate->getLatitude(), (float) $coordinate->getLongitude());

        return $timestamp > $sunInfo['sunset'] || $timestamp < $sunInfo['sunrise'];
    }
}
