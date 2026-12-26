<?php

declare(strict_types=1);

namespace App\Component\Activity;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Data\HrvSeries;
use App\Component\Activity\Data\RouteSeries;
use App\Component\Activity\Data\SwimSeries;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Sport\SportDetails;

interface ActivityPresentationDataProvider
{
    public function accountId(): int;

    /**
     * @throws ActivityPresentationNotFoundException
     */
    public function activity(int $activityId): ActivityDetails;

    public function trackdata(int $activityId): TrackSeries;

    public function swimdata(int $activityId): SwimSeries;

    public function route(int $routeId): ?RouteSeries;

    public function hrv(int $activityId): HrvSeries;

    public function raceResult(int $activityId): ?RaceResultDetails;

    public function sport(int $sportId): SportDetails;

    public function type(int $typeId): ActivityTypeDetails;

    /**
     * @return list<EquipmentDetails>
     */
    public function equipmentForActivity(int $activityId): array;

    public function equipmentTypeName(int $equipmentTypeId): string;

    /**
     * @return list<TagDetails>
     */
    public function tagForActivity(int $activityId): array;
}
