<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\HrvSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;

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
