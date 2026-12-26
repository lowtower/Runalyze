<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Model;

interface ActivityPresentationDataProvider
{
    public function accountId(): int;

    /**
     * @throws ActivityPresentationNotFoundException
     */
    public function activity(int $activityId): Model\Activity\Entity;

    public function trackdata(int $activityId): Model\Trackdata\Entity;

    public function swimdata(int $activityId): Model\Swimdata\Entity;

    public function route(int $routeId): ?Model\Route\Entity;

    public function hrv(int $activityId): Model\HRV\Entity;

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
