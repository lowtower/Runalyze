<?php

declare(strict_types=1);

namespace App\EntityListener;

use App\Component\Activity\BestEffort\BestEffortUpdater;
use App\Entity\Trackdata;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;

#[AsEntityListener(event: 'postPersist', lazy: true, entity: Trackdata::class)]
#[AsEntityListener(event: 'postUpdate', lazy: true, entity: Trackdata::class)]
#[AsEntityListener(event: 'postRemove', lazy: true, entity: Trackdata::class)]
class TrackdataListener
{
    public function __construct(
        private readonly BestEffortUpdater $bestEffortUpdater
    ) {}

    public function postPersist(Trackdata $trackdata): void
    {
        $this->updateBestEfforts($trackdata);
    }

    public function postUpdate(Trackdata $trackdata): void
    {
        $this->updateBestEfforts($trackdata);
    }

    public function postRemove(Trackdata $trackdata): void
    {
        $activityId = $trackdata->getActivity()?->getId();

        if ($activityId !== null) {
            $this->bestEffortUpdater->remove($activityId);
        }
    }

    private function updateBestEfforts(Trackdata $trackdata): void
    {
        $activity = $trackdata->getActivity();
        $activityId = $activity?->getId();
        $accountId = $trackdata->getAccount()?->getId();

        if ($activityId !== null && $accountId !== null) {
            $this->bestEffortUpdater->update(
                $activityId,
                $accountId,
                $trackdata->toTrackSeries(),
                $activity->isPowerCalculated() === true,
                $activity->getRoute()?->getElevations() ?? []
            );
        }
    }
}
