<?php

namespace App\Bridge\Activity\Calculation;

use App\Component\Date\LocalTime;
use App\Entity\Route;
use App\Entity\Training;
use DateTimeImmutable;
use League\Geotools\Coordinate\CoordinateInterface;
use League\Geotools\Geohash\Geohash;

class NightDetector
{
    private const int SECONDS_PER_DEGREE = 240;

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

        /** @var Geohash $geohash */
        $geohash = new Geohash()->decode($startpoint);
        $midpoint = new LocalTime((int) ($activity->getTime() + 0.5 * ($activity->getS() ?? 0.0)))
            ->toInstant($activity->getTimezoneOffset(), $activity->getAccount()->getDateTimeZone());

        return $this->isNight($midpoint->getTimestamp(), $geohash->getCoordinate());
    }

    private function isNight(int $timestamp, CoordinateInterface $coordinate): bool
    {
        $longitude = (float) $coordinate->getLongitude();
        // date_sun_info() uses the date in the default time zone, but the sun follows the date at the longitude.
        $solarDate = new DateTimeImmutable(gmdate('Y-m-d 12:00', $timestamp + (int) ($longitude * self::SECONDS_PER_DEGREE)));
        $sunInfo = date_sun_info($solarDate->getTimestamp(), (float) $coordinate->getLatitude(), $longitude);

        return $timestamp > $sunInfo['sunset'] || $timestamp < $sunInfo['sunrise'];
    }
}
