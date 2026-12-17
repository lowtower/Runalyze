<?php

namespace Runalyze\Bundle\CoreBundle\EntityListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\PersistentCollection;
use Runalyze\Bundle\CoreBundle\Entity\Equipment;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\EquipmentRepository;

#[AsDoctrineListener(event: 'onFlush', connection: 'default')]
class EquipmentUpdateSubscriber
{
    public function __construct(
        private readonly EquipmentRepository $equipmentRepository
    ) {}

    public function onFlush(OnFlushEventArgs $args): void
    {
        $entityManager = $args->getObjectManager();
        $unitOfWork = $entityManager->getUnitOfWork();

        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof Training) {
                $entityChangeSet = $unitOfWork->getEntityChangeSet($entity);

                $this->updateStatisticsForEquipment(
                    $entity,
                    new PreUpdateEventArgs($entity, $entityManager, $entityChangeSet)
                );
            }
        }
    }

    protected function updateStatisticsForEquipment(Training $activity, PreUpdateEventArgs $args): void
    {
        $newEquipment = [];
        $removedEquipment = [];
        $objectManager = $args->getObjectManager();
        $unitOfWork = $objectManager->getUnitOfWork();
        $updates = $unitOfWork->getScheduledCollectionUpdates();

        foreach ($updates as $collection) {
            if (
                $collection->isDirty() && $collection->getTypeClass()
                    ->getName() == Equipment::class
                && $collection->getOwner() instanceof Training && $collection->getOwner()
                    ->getId() == $activity->getId()
            ) {
                /** @var PersistentCollection<array-key, Equipment> $collection */
                $newEquipment = $collection->getInsertDiff();
                $removedEquipment = $collection->getDeleteDiff();
            }
        }

        $duration = (int) $activity->getS();
        $distance = (float) $activity->getDistance();
        $oldDuration = $args->hasChangedField('s') ? (int) $args->getOldValue('s') : $duration;
        $oldDistance = $args->hasChangedField('distance') ? (float) $args->getOldValue('distance') : $distance;

        if ($removedEquipment !== []) {
            $this->equipmentRepository->updateEquipment($removedEquipment, -$oldDuration, -$oldDistance, false);
        }

        if ($newEquipment !== []) {
            $this->equipmentRepository->updateEquipment($newEquipment, $duration, $distance, false);
        }

        $unchangedEquipment = [];
        if ($duration !== $oldDuration || $distance !== $oldDistance) {
            foreach ($activity->getEquipment() as $equipment) {
                if (! in_array($equipment, $newEquipment, true)) {
                    $unchangedEquipment[] = $equipment;
                }
            }

            $this->equipmentRepository->updateEquipment($unchangedEquipment, $duration - $oldDuration, $distance - $oldDistance, false);
        }

        $metaData = $objectManager->getClassMetadata(Equipment::class);

        foreach (array_merge($removedEquipment, $newEquipment, $unchangedEquipment) as $equipment) {
            $unitOfWork->computeChangeSet($metaData, $equipment);
        }
    }
}
