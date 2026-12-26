<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\EntityListener;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Raceresult;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\EntityListener\RaceResultListener;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;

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
