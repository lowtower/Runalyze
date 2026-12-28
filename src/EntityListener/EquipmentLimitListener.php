<?php

declare(strict_types=1);

namespace App\EntityListener;

use App\Component\Notifications\Message\EquipmentLimitReachedMessage;
use App\Entity\Equipment;
use App\Entity\Notification;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\Clock\ClockInterface;

/**
 * Notifies the account once when an update moves equipment to the maximal distance or duration of its type.
 *
 * The priority is lower than the one of EquipmentUpdateSubscriber, which adds the values of edited activities.
 */
#[AsDoctrineListener(event: Events::onFlush, priority: -10)]
final readonly class EquipmentLimitListener
{
    public function __construct(
        private ClockInterface $clock
    ) {}

    public function onFlush(OnFlushEventArgs $args): void
    {
        $entityManager = $args->getObjectManager();
        $unitOfWork = $entityManager->getUnitOfWork();

        foreach ($unitOfWork->getScheduledEntityUpdates() as $equipment) {
            if (! $equipment instanceof Equipment || ! $equipment->isActive()) {
                continue;
            }

            $changes = $unitOfWork->getEntityChangeSet($equipment);
            $type = $equipment->getType();
            $previousDistance = (float) ($changes['distance'][0] ?? $equipment->getDistance())
                + (int) ($changes['additionalKm'][0] ?? $equipment->getAdditionalKm());
            $previousTime = (int) ($changes['time'][0] ?? $equipment->getTime());

            if (! $type->isLimitReached($previousDistance, $previousTime)
                && $type->isLimitReached($equipment->getTotalDistance(), $equipment->getTime())) {
                $notification = Notification::createFromMessage(
                    new EquipmentLimitReachedMessage($equipment->getName()),
                    $equipment->getAccount(),
                    $this->clock->now()->getTimestamp()
                );
                $entityManager->persist($notification);
                $unitOfWork->computeChangeSet($entityManager->getClassMetadata(Notification::class), $notification);
            }
        }
    }
}
