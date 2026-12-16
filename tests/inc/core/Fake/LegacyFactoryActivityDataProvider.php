<?php

declare(strict_types=1);

namespace Runalyze\Tests\Fake;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationDataProvider;
use Runalyze\Model;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Adapter for integration tests that still share the legacy PDO transaction.
 */
final readonly class LegacyFactoryActivityDataProvider implements ActivityPresentationDataProvider
{
    private Model\Factory $factory;

    public function __construct(
        private int $accountId,
        TranslatorInterface $translator
    ) {
        $this->factory = new Model\Factory($accountId, $translator);
    }

    public function accountId(): int
    {
        return $this->accountId;
    }

    public function activity(int $activityId): Model\Activity\Entity
    {
        return $this->factory->activity($activityId);
    }

    public function trackdata(int $activityId): Model\Trackdata\Entity
    {
        return $this->factory->trackdata($activityId);
    }

    public function swimdata(int $activityId): Model\Swimdata\Entity
    {
        return $this->factory->swimdata($activityId);
    }

    public function route(int $routeId): Model\Route\Entity
    {
        return $this->factory->route($routeId);
    }

    public function hrv(int $activityId): Model\HRV\Entity
    {
        return $this->factory->hrv($activityId);
    }

    public function raceResult(int $activityId): Model\RaceResult\Entity
    {
        return $this->factory->raceResult($activityId);
    }

    public function sport(int $sportId): Model\Sport\Entity
    {
        return $this->factory->sport($sportId);
    }

    public function type(int $typeId): Model\Type\Entity
    {
        return $this->factory->type($typeId);
    }

    /**
     * @return list<Model\Equipment\Entity>
     */
    public function equipmentForActivity(int $activityId): array
    {
        /** @var list<Model\Equipment\Entity> $equipment */
        $equipment = $this->factory->equipmentForActivity($activityId);

        return $equipment;
    }

    public function equipmentType(int $equipmentTypeId): Model\EquipmentType\Entity
    {
        return $this->factory->equipmentType($equipmentTypeId);
    }

    /**
     * @return list<Model\Tag\Entity>
     */
    public function tagForActivity(int $activityId): array
    {
        /** @var list<Model\Tag\Entity> $tags */
        $tags = $this->factory->tagForActivity($activityId);

        return $tags;
    }
}
