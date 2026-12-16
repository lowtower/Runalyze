<?php

declare(strict_types=1);

namespace Runalyze\Tests\Fake;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationDataProvider;
use Runalyze\Model;

final readonly class InMemoryActivityPresentationDataProvider implements ActivityPresentationDataProvider
{
    public function __construct(
        private Model\Activity\Entity $activity,
        private Model\Trackdata\Entity $trackdata,
        private Model\Swimdata\Entity $swimdata,
        private Model\Route\Entity $route,
        private Model\HRV\Entity $hrv,
        private Model\Sport\Entity $sport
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

    public function raceResult(int $activityId): Model\RaceResult\Entity
    {
        return new Model\RaceResult\Entity();
    }

    public function sport(int $sportId): Model\Sport\Entity
    {
        return $this->sport;
    }

    public function type(int $typeId): Model\Type\Entity
    {
        return new Model\Type\Entity();
    }

    /**
     * @return list<Model\Equipment\Entity>
     */
    public function equipmentForActivity(int $activityId): array
    {
        return [];
    }

    public function equipmentType(int $equipmentTypeId): Model\EquipmentType\Entity
    {
        return new Model\EquipmentType\Entity();
    }

    /**
     * @return list<Model\Tag\Entity>
     */
    public function tagForActivity(int $activityId): array
    {
        return [];
    }
}
