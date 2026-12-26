<?php

declare(strict_types=1);

namespace App\Tests\EntityListener;

use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Raceresult;
use App\Entity\Sport;
use App\Entity\Training;
use App\EntityListener\RaceResultListener;
use App\Services\Recalculation\RecalculationManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class RaceResultListenerTest extends TestCase
{
    public function testRunningRaceWithVO2maxSchedulesCorrectionFactor(): void
    {
        $account = new Account(1_700_000_000);
        $activity = new Training()
            ->setSport(new Sport()->setInternalSportId(InternalSport::Running->value))
            ->setUseVO2max(true)
            ->setVO2max(50.0);
        $race = new Raceresult()->setAccount($account)->setActivity($activity);

        $recalculationManager = $this->createMock(RecalculationManager::class);
        $recalculationManager->expects($this->once())
            ->method('scheduleEffectiveVO2maxCorrectionFactorCalculation')
            ->with($account);

        new RaceResultListener($recalculationManager)->postPersist($race);
    }

    public function testRaceWithoutActivityIsIgnored(): void
    {
        $recalculationManager = $this->createMock(RecalculationManager::class);
        $recalculationManager->expects($this->never())
            ->method('scheduleEffectiveVO2maxCorrectionFactorCalculation');

        new RaceResultListener($recalculationManager)->postRemove(new Raceresult());
    }
}
