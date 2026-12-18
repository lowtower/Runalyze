<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Activity;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContext;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;

class ActivityContextFactory
{
    public function __construct(
        private readonly TrainingRepository $trainingRepository
    ) {}

    public function getContext(Training $activity): ActivityContext
    {
        return new ActivityContext(
            $activity,
            $activity->getTrackdata(),
            $activity->getSwimdata(),
            $activity->getRoute(),
            $activity->getHrv(),
            $activity->getRaceresult()
        );
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getContextById(int $activityId, int $accountId): ActivityContext
    {
        $activity = $this->trainingRepository->findForAccount($activityId, $accountId);

        if (! $activity instanceof Training) {
            throw new InvalidArgumentException('Unknown activity (id = ' . $activityId . ').');
        }

        return $this->getContext($activity);
    }
}
