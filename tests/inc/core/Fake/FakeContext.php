<?php

namespace Runalyze\Tests\Fake;

use DateTimeZone;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Model\Activity;
use Runalyze\Model\HRV;
use Runalyze\Model\Route;
use Runalyze\Model\Sport;
use Runalyze\Model\Swimdata;
use Runalyze\Model\Trackdata;

/**
 * Fake activity context
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity
 */
final class FakeContext extends ActivityPresentationContext
{
    public function __construct(
        Activity\Entity $activity,
        Trackdata\Entity $trackdata,
        Swimdata\Entity $swimdata,
        Route\Entity $route,
        HRV\Entity $hrv,
        Sport\Entity $sport,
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

    public static function onlyWithActivity(Activity\Entity $activity): self
    {
        return new self(
            $activity,
            new Trackdata\Entity([]),
            new Swimdata\Entity([]),
            new Route\Entity([]),
            new HRV\Entity([]),
            new Sport\Entity([])
        );
    }

    public static function withDefaultSport(
        Activity\Entity $activity,
        ?Trackdata\Entity $trackdata = null,
        ?Route\Entity $route = null,
        DateTimeZone $accountTimezone = new DateTimeZone('UTC')
    ): self {
        if (! $trackdata instanceof Trackdata\Entity) {
            $trackdata = new Trackdata\Entity([]);
        }

        if (! $route instanceof Route\Entity) {
            $route = new Route\Entity([]);
        }

        return new self(
            $activity,
            $trackdata,
            new Swimdata\Entity([]),
            $route,
            new HRV\Entity([]),
            new Sport\Entity([
                Sport\Entity::NAME => 'Sport',
                Sport\Entity::PACE_UNIT => PaceUnit::SecondsPerKilometer->value,
                Sport\Entity::HAS_DISTANCES => true,
                Sport\Entity::IS_OUTSIDE => true,
            ]),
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
            new Activity\Entity([], new FakeTranslator()),
            new Trackdata\Entity([]),
            new Swimdata\Entity([]),
            new Route\Entity([]),
            new HRV\Entity([]),
            new Sport\Entity([])
        );
    }

    public static function indoorContext(): self
    {
        return new self(
            new Activity\Entity([
                Activity\Entity::TIMESTAMP => time(),
                Activity\Entity::TIMESTAMP_CREATED => time(),
                Activity\Entity::TIME_IN_SECONDS => 600,
                Activity\Entity::ENERGY => 120,
                Activity\Entity::ELAPSED_TIME => 650,
                Activity\Entity::HR_AVG => 140,
                Activity\Entity::HR_MAX => 160,
                Activity\Entity::TRIMP => 50,
            ], new FakeTranslator()),
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [100, 200, 300, 400, 500, 600],
                Trackdata\Entity::HEARTRATE => [120, 130, 140, 140, 150, 160],
            ]),
            new Swimdata\Entity([]),
            new Route\Entity([]),
            new HRV\Entity([]),
            new Sport\Entity([
                Sport\Entity::NAME => 'Sport',
                Sport\Entity::PACE_UNIT => PaceUnit::SecondsPerKilometer->value,
                Sport\Entity::HAS_DISTANCES => false,
                Sport\Entity::IS_OUTSIDE => false,
            ])
        );
    }

    public static function outdoorContext(): self
    {
        return new self(
            new Activity\Entity([
                Activity\Entity::TIMESTAMP => time(),
                Activity\Entity::TIMESTAMP_CREATED => time(),
                Activity\Entity::TIME_IN_SECONDS => 600,
                Activity\Entity::DISTANCE => 2.0,
                Activity\Entity::ENERGY => 120,
                Activity\Entity::ELAPSED_TIME => 650,
                Activity\Entity::HR_AVG => 140,
                Activity\Entity::HR_MAX => 160,
                Activity\Entity::TRIMP => 50,
                Activity\Entity::CADENCE => 90,
            ], new FakeTranslator()),
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [100, 200, 300, 400, 500, 600],
                Trackdata\Entity::HEARTRATE => [120, 130, 140, 140, 150, 160],
                Trackdata\Entity::DISTANCE => [0.3, 0.6, 0.9, 1.25, 1.6, 2.0],
                Trackdata\Entity::CADENCE => [90, 90, 90, 90, 90, 90],
            ]),
            new Swimdata\Entity([]),
            new Route\Entity([
                Route\Entity::NAME => 'Some route',
                Route\Entity::DISTANCE => 2.0,
                Route\Entity::ELEVATION => 20,
                Route\Entity::ELEVATION_UP => 20,
                Route\Entity::ELEVATION_DOWN => 20,
                Route\Entity::ELEVATIONS_ORIGINAL => [100, 105, 110, 120, 115, 100],
                Route\Entity::GEOHASHES => ['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg', 'u0v90ze0s5qq', 'u0v92b708c70', 'u0v92chhefmz'],
            ]),
            new HRV\Entity([]),
            new Sport\Entity([
                Sport\Entity::NAME => 'Sport',
                Sport\Entity::PACE_UNIT => PaceUnit::SecondsPerKilometer->value,
                Sport\Entity::HAS_DISTANCES => true,
                Sport\Entity::IS_OUTSIDE => true,
            ])
        );
    }
}
