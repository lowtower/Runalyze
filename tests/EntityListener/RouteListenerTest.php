<?php

declare(strict_types=1);

namespace App\Tests\EntityListener;

use App\Component\Activity\BestEffort\BestEffortType;
use App\Component\Activity\BestEffort\BestEffortUpdater;
use App\Entity\BestEffort;
use App\Entity\Route;
use App\Entity\Trackdata;
use App\Entity\Training;
use App\Tests\Repository\AbstractRepositoryTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('requiresDoctrine')]
final class RouteListenerTest extends AbstractRepositoryTestCase
{
    private const float TIME = 100.0;

    public function testGradeAdjustedTimesFollowTheElevations(): void
    {
        $activity = $this->saveActivity(range(0, 100, 10));
        $uphill = $this->gradeAdjustedTime($activity);
        $this->assertLessThan(self::TIME, $uphill);

        $route = $activity->getRoute();
        $this->assertInstanceOf(Route::class, $route);
        $route->setElevationsCorrected(array_fill(0, 11, 100));
        $this->getEntityManager()->flush();

        $this->assertSame(self::TIME, $this->gradeAdjustedTime($activity));

        $route->setElevationsCorrected(null);
        $this->getEntityManager()->flush();

        $this->assertSame($uphill, $this->gradeAdjustedTime($activity));
    }

    public function testMissingBestEffortsUseTheStoredElevations(): void
    {
        $activity = $this->saveActivity(range(0, 100, 10));
        $time = $this->gradeAdjustedTime($activity);
        $updater = self::getContainer()->get(BestEffortUpdater::class);
        $updater->remove((int) $activity->getId());

        $this->assertSame(1, $updater->calculateMissing((int) $this->getDefaultAccount()->getId()));
        $this->assertSame($time, $this->gradeAdjustedTime($activity));
    }

    /**
     * @param list<int> $elevations
     */
    private function saveActivity(array $elevations): Training
    {
        $account = $this->getDefaultAccount();
        $activity = $this->getActivityForDefaultAccount();
        $activity->setRoute(new Route()->setAccount($account)->setElevationsOriginal($elevations));
        $activity->setTrackdata(
            new Trackdata()
                ->setActivity($activity)
                ->setAccount($account)
                ->setTime(range(0, 100, 10))
                ->setDistance(array_map(static fn (int $i): float => $i * 0.04, range(0, 10)))
        );
        $this->getEntityManager()->getRepository(Training::class)->save($activity);

        return $activity;
    }

    private function gradeAdjustedTime(Training $activity): float
    {
        return (float) $this->getEntityManager()->createQueryBuilder()
            ->select('b.value')
            ->from(BestEffort::class, 'b')
            ->where('b.activity = :activity AND b.type = :type AND b.length = 400')
            ->setParameter('activity', $activity)
            ->setParameter('type', BestEffortType::GradeAdjusted)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
