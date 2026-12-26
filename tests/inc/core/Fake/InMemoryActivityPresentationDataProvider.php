<?php

declare(strict_types=1);

namespace Runalyze\Tests\Fake;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationDataProvider;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityTypeDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\EquipmentDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\RaceResultDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\TagDetails;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Model;

final readonly class InMemoryActivityPresentationDataProvider implements ActivityPresentationDataProvider
{
    public function __construct(
        private Model\Activity\Entity $activity,
        private Model\Trackdata\Entity $trackdata,
        private Model\Swimdata\Entity $swimdata,
        private Model\Route\Entity $route,
        private Model\HRV\Entity $hrv,
        private SportDetails $sport
    ) {}

    public function accountId(): int
    {
        return 0;
    }

    public function activity(int $activityId): Model\Activity\Entity
    {
        return $this->activity;
    }

    public function trackdata(int $activityId): Model\Trackdata\Entity
    {
        return $this->trackdata;
    }

    public function swimdata(int $activityId): Model\Swimdata\Entity
    {
        return $this->swimdata;
    }

    public function route(int $routeId): Model\Route\Entity
    {
        return $this->route;
    }

    public function hrv(int $activityId): Model\HRV\Entity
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
