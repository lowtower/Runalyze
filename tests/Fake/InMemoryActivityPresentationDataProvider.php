<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\Component\Activity\ActivityPresentationDataProvider;
use App\Component\Activity\ActivityTypeDetails;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Data\HrvSeries;
use App\Component\Activity\Data\RouteSeries;
use App\Component\Activity\Data\SwimSeries;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\EquipmentDetails;
use App\Component\Activity\RaceResultDetails;
use App\Component\Activity\TagDetails;
use App\Component\Sport\SportDetails;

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
