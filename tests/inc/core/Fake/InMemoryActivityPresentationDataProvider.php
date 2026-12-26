<?php

declare(strict_types=1);

namespace Runalyze\Tests\Fake;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationDataProvider;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityTypeDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\HrvSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\EquipmentDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\RaceResultDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\TagDetails;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;

final readonly class InMemoryActivityPresentationDataProvider implements ActivityPresentationDataProvider
{
    public function __construct(
        private ActivityDetails $activity,
        private TrackSeries $trackdata,
        private SwimSeries $swimdata,
        private RouteSeries $route,
        private HrvSeries $hrv,
        private SportDetails $sport
    ) {}

    public function accountId(): int
    {
        return 0;
    }

    public function activity(int $activityId): ActivityDetails
    {
        return $this->activity;
    }

    public function trackdata(int $activityId): TrackSeries
    {
        return $this->trackdata;
    }

    public function swimdata(int $activityId): SwimSeries
    {
        return $this->swimdata;
    }

    public function route(int $routeId): RouteSeries
    {
        return $this->route;
    }

    public function hrv(int $activityId): HrvSeries
    {
        return $this->hrv;
    }

    public function raceResult(int $activityId): ?RaceResultDetails
    {
        return null;
    }

    public function sport(int $sportId): SportDetails
    {
        return $this->sport;
    }

    public function type(int $typeId): ActivityTypeDetails
    {
        return new ActivityTypeDetails();
    }

    /**
     * @return list<EquipmentDetails>
     */
    public function equipmentForActivity(int $activityId): array
    {
        return [];
    }

    public function equipmentTypeName(int $equipmentTypeId): string
    {
        return '';
    }

    /**
     * @return list<TagDetails>
     */
    public function tagForActivity(int $activityId): array
    {
        return [];
    }
}
