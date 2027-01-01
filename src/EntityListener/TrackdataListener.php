<?php

declare(strict_types=1);

namespace App\EntityListener;

use App\Component\Activity\BestEffort\BestEffortUpdater;
use App\Component\Activity\Intensity\HeartRateDistributionUpdater;
use App\Entity\Trackdata;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use JsonException;

#[AsEntityListener(event: 'postPersist', lazy: true, entity: Trackdata::class)]
#[AsEntityListener(event: 'postUpdate', lazy: true, entity: Trackdata::class)]
#[AsEntityListener(event: 'postRemove', lazy: true, entity: Trackdata::class)]
class TrackdataListener
{
    public function __construct(
        private readonly BestEffortUpdater $bestEffortUpdater,
        private readonly HeartRateDistributionUpdater $heartRateDistributionUpdater
    ) {}

    /**
     * @throws JsonException
     */
    public function postPersist(Trackdata $trackdata): void
    {
        $this->updateDerivedData($trackdata);
    }

    /**
     * @throws JsonException
     */
    public function postUpdate(Trackdata $trackdata): void
    {
        $this->updateDerivedData($trackdata);
    }

    public function postRemove(Trackdata $trackdata): void
    {
        $activityId = $trackdata->getActivity()?->getId();

        if ($activityId !== null) {
            $this->bestEffortUpdater->remove($activityId);
            $this->heartRateDistributionUpdater->remove($activityId);
        }
    }

    /**
     * @throws JsonException
     */
    private function updateDerivedData(Trackdata $trackdata): void
    {
        $activity = $trackdata->getActivity();
        $activityId = $activity?->getId();
        $accountId = $trackdata->getAccount()?->getId();

        if ($activityId !== null && $accountId !== null) {
            $series = $trackdata->toTrackSeries();
            $this->heartRateDistributionUpdater->update($activityId, $accountId, $series);
            $this->bestEffortUpdater->update(
                $activityId,
                $accountId,
                $series,
                $activity->isPowerCalculated() === true,
                $activity->getRoute()?->getElevations() ?? []
            );
        }
    }
}
