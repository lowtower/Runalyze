<?php

declare(strict_types=1);

namespace App\Tests\EntityListener;

use App\Component\Activity\Pause\Pause;
use App\Component\Activity\Pause\PauseCollection;
use App\Entity\BestEffort;
use App\Entity\Trackdata;
use App\Entity\Training;
use App\Tests\Repository\AbstractRepositoryTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('requiresDoctrine')]
final class TrackdataListenerTest extends AbstractRepositoryTestCase
{
    public function testBestEffortsFollowTheTrackdata(): void
    {
        $activity = $this->saveActivityWithTrackdata();
        $trackdata = $activity->getTrackdata();
        $this->assertInstanceOf(Trackdata::class, $trackdata);

        $this->assertSame([
            'adjusted 400' => 100.0,
            'distance 400' => 100.0,
            'duration 30' => 120.0,
            'duration 60' => 240.0,
            'power 30' => 250.0,
            'power 60' => 250.0,
        ], $this->storedBestEfforts($activity));

        $trackdata->setDistance(null);
        $this->getEntityManager()->flush();

        $this->assertSame([
            'power 30' => 250.0,
            'power 60' => 250.0,
        ], $this->storedBestEfforts($activity));

        $activity->setTrackdata();
        $this->getEntityManager()->remove($trackdata);
        $this->getEntityManager()->flush();

        $this->assertSame([], $this->storedBestEfforts($activity));
    }

    public function testPausesOfTheTrackdataCountAsTime(): void
    {
        $activity = $this->saveActivityWithTrackdata(new PauseCollection([new Pause(50, 20.0)]));

        $this->assertSame(120.0, $this->storedBestEfforts($activity)['distance 400']);
    }

    public function testHeartRateDistributionFollowsTheTrackdata(): void
    {
        $activity = $this->saveActivityWithTrackdata();
        $trackdata = $activity->getTrackdata();
        $this->assertInstanceOf(Trackdata::class, $trackdata);
        $this->assertNull($this->storedSecondsByHeartRate($activity));

        $trackdata->setHeartrate([0, 120, 120, 120, 120, 120, 120, 150, 150, 150, 150]);
        $this->getEntityManager()->flush();

        $this->assertSame([
            120 => 60,
            150 => 40,
        ], $this->storedSecondsByHeartRate($activity));

        $trackdata->setHeartrate(array_fill(0, 11, 130));
        $this->getEntityManager()->flush();

        $this->assertSame([
            130 => 100,
        ], $this->storedSecondsByHeartRate($activity));

        $activity->setTrackdata();
        $this->getEntityManager()->remove($trackdata);
        $this->getEntityManager()->flush();

        $this->assertNull($this->storedSecondsByHeartRate($activity));
    }

    public function testBestEffortsAreRemovedWithTheActivity(): void
    {
        $this->getEntityManager()->getRepository(Training::class)->remove($this->saveActivityWithTrackdata());

        $this->assertSame(0, $this->getEntityManager()->getRepository(BestEffort::class)->count());
    }

    private function saveActivityWithTrackdata(PauseCollection $pauses = new PauseCollection()): Training
    {
        $account = $this->getDefaultAccount();
        $activity = $this->getActivityForDefaultAccount();
        $activity->setPower(250)->setPowerCalculated(false);
        $activity->setTrackdata(
            new Trackdata()
                ->setActivity($activity)
                ->setAccount($account)
                ->setTime(range(0, 100, 10))
                ->setDistance(array_map(static fn (int $i): float => $i * 0.04, range(0, 10)))
                ->setPower(array_fill(0, 11, 250))
                ->setPauses($pauses)
        );
        $this->getEntityManager()->getRepository(Training::class)->save($activity);

        return $activity;
    }

    /**
     * @return array<int, int>|null
     */
    private function storedSecondsByHeartRate(Training $activity): ?array
    {
        $seconds = $this->getEntityManager()->getConnection()->fetchOne('SELECT seconds FROM runalyze_heart_rate_distribution WHERE activity_id = ?', [$activity->getId()]);

        return $seconds === false ? null : json_decode((string) $seconds, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, float>
     */
    private function storedBestEfforts(Training $activity): array
    {
        $values = [];

        foreach ($this->getEntityManager()->getRepository(BestEffort::class)->findBy([
            'activity' => $activity,
        ], [
            'type' => 'ASC',
            'length' => 'ASC',
        ]) as $bestEffort) {
            $values[$bestEffort->type->value . ' ' . $bestEffort->length] = $bestEffort->value;
        }

        return $values;
    }
}
