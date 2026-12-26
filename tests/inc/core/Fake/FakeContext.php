<?php

namespace Runalyze\Tests\Fake;

use DateTimeZone;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\HrvSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;

/**
 * Fake activity context
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity
 */
final class FakeContext extends ActivityPresentationContext
{
    public function __construct(
        ActivityDetails $activity,
        TrackSeries $trackdata,
        SwimSeries $swimdata,
        RouteSeries $route,
        HrvSeries $hrv,
        SportDetails $sport,
        DateTimeZone $accountTimezone = new DateTimeZone('UTC')
    ) {
        $translator = new FakeTranslator();

        parent::__construct(
            $activity->id() ?? 0,
            0,
            $translator,
            new InMemoryActivityPresentationDataProvider($activity, $trackdata, $swimdata, $route, $hrv, $sport),
            new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)),
            $accountTimezone
        );

        // Export fixtures can contain a route without a persisted route id.
        $this->Route = $route;
    }

    public static function onlyWithActivity(ActivityDetails $activity): self
    {
        return new self(
            $activity,
            new TrackSeries([]),
            new SwimSeries([]),
            new RouteSeries([]),
            new HrvSeries([]),
            new SportDetails()
        );
    }

    public static function withDefaultSport(
        ActivityDetails $activity,
        ?TrackSeries $trackdata = null,
        ?RouteSeries $route = null,
        DateTimeZone $accountTimezone = new DateTimeZone('UTC')
    ): self {
        if (! $trackdata instanceof TrackSeries) {
            $trackdata = new TrackSeries([]);
        }

        if (! $route instanceof RouteSeries) {
            $route = new RouteSeries([]);
        }

        return new self(
            $activity,
            $trackdata,
            new SwimSeries([]),
            $route,
            new HrvSeries([]),
            new SportDetails(name: 'Sport', paceUnit: PaceUnit::SecondsPerKilometer, hasDistances: true, isOutside: true),
            $accountTimezone
        );
    }

    /**
     * @return FakeContext[]
     */
    public static function examplaryContexts(): array
    {
        return [
            self::emptyContext(),
            self::indoorContext(),
            self::outdoorContext(),
        ];
    }

    public static function emptyContext(): self
    {
        return new self(
            new ActivityDetails([], new FakeTranslator()),
            new TrackSeries([]),
            new SwimSeries([]),
            new RouteSeries([]),
            new HrvSeries([]),
            new SportDetails()
        );
    }

    public static function indoorContext(): self
    {
        return new self(
            new ActivityDetails([
                ActivityDetails::TIMESTAMP => time(),
                ActivityDetails::TIMESTAMP_CREATED => time(),
                ActivityDetails::TIME_IN_SECONDS => 600,
                ActivityDetails::ENERGY => 120,
                ActivityDetails::ELAPSED_TIME => 650,
                ActivityDetails::HR_AVG => 140,
                ActivityDetails::HR_MAX => 160,
                ActivityDetails::TRIMP => 50,
            ], new FakeTranslator()),
            new TrackSeries([
                TrackSeries::TIME => [100, 200, 300, 400, 500, 600],
                TrackSeries::HEARTRATE => [120, 130, 140, 140, 150, 160],
            ]),
            new SwimSeries([]),
            new RouteSeries([]),
            new HrvSeries([]),
            new SportDetails(name: 'Sport', paceUnit: PaceUnit::SecondsPerKilometer, hasDistances: false, isOutside: false)
        );
    }

    public static function outdoorContext(): self
    {
        return new self(
            new ActivityDetails([
                ActivityDetails::TIMESTAMP => time(),
                ActivityDetails::TIMESTAMP_CREATED => time(),
                ActivityDetails::TIME_IN_SECONDS => 600,
                ActivityDetails::DISTANCE => 2.0,
                ActivityDetails::ENERGY => 120,
                ActivityDetails::ELAPSED_TIME => 650,
                ActivityDetails::HR_AVG => 140,
                ActivityDetails::HR_MAX => 160,
                ActivityDetails::TRIMP => 50,
                ActivityDetails::CADENCE => 90,
            ], new FakeTranslator()),
            new TrackSeries([
                TrackSeries::TIME => [100, 200, 300, 400, 500, 600],
                TrackSeries::HEARTRATE => [120, 130, 140, 140, 150, 160],
                TrackSeries::DISTANCE => [0.3, 0.6, 0.9, 1.25, 1.6, 2.0],
                TrackSeries::CADENCE => [90, 90, 90, 90, 90, 90],
            ]),
            new SwimSeries([]),
            new RouteSeries([
                RouteSeries::NAME => 'Some route',
                RouteSeries::DISTANCE => 2.0,
                RouteSeries::ELEVATION => 20,
                RouteSeries::ELEVATION_UP => 20,
                RouteSeries::ELEVATION_DOWN => 20,
                RouteSeries::ELEVATIONS_ORIGINAL => [100, 105, 110, 120, 115, 100],
                RouteSeries::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg', 'u0v90ze0s5qq', 'u0v92b708c70', 'u0v92chhefmz'],
            ]),
            new HrvSeries([]),
            new SportDetails(name: 'Sport', paceUnit: PaceUnit::SecondsPerKilometer, hasDistances: true, isOutside: true)
        );
    }
}
