<?php

declare(strict_types=1);

namespace App\EntityListener;

use App\Entity\Account;
use App\Entity\Raceresult;
use App\Entity\Training;
use App\Services\Recalculation\RecalculationManager;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;

#[AsEntityListener(event: 'postPersist', lazy: true, entity: Raceresult::class)]
#[AsEntityListener(event: 'postUpdate', lazy: true, entity: Raceresult::class)]
#[AsEntityListener(event: 'postRemove', lazy: true, entity: Raceresult::class)]
class RaceResultListener
{
    public function __construct(
        protected RecalculationManager $RecalculationManager
    ) {}

    public function postPersist(Raceresult $race): void
    {
        $this->scheduleCorrectionFactorRecalculationIfRequired($race);
    }

    public function postUpdate(Raceresult $race): void
    {
        $this->scheduleCorrectionFactorRecalculationIfRequired($race);
    }

    public function postRemove(Raceresult $race): void
    {
        $this->scheduleCorrectionFactorRecalculationIfRequired($race);
    }

    protected function scheduleCorrectionFactorRecalculationIfRequired(Raceresult $race): void
    {
        $activity = $race->getActivity();
        $account = $race->getAccount();

        if (
            $activity instanceof Training
            && $account instanceof Account
            && $activity->getSport()
                ->getInternalSport()
                ->isRunning()
            && $activity->getUseVO2max()
            && $activity->getVO2max() > 0
        ) {
            $this->RecalculationManager->scheduleEffectiveVO2maxCorrectionFactorCalculation($account);
        }
    }
}
