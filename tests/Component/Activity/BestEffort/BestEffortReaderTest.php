<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\BestEffort;

use App\Component\Activity\BestEffort\BestEffortReader;
use App\Component\Activity\BestEffort\BestEffortType;
use App\Entity\BestEffort;
use App\Entity\Sport;
use App\Entity\Trackdata;
use App\Entity\Training;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
final class BestEffortReaderTest extends AbstractFixturesAwareWebTestCase
{
    public function testFindsTheShortestTimesAndTheLongestDistancesAndHighestPower(): void
    {
        $first = $this->addActivity(1000, distance: 90.0, duration: 200.0, power: 300.0);
        $second = $this->addActivity(2000, distance: 80.0, duration: 190.0, power: 310.0);

        $this->assertSame([
            'distance' => [
                400 => [
                    'value' => 80.0,
                    'activity' => $second->getId(),
                    'time' => 2000,
                ],
            ],
            'duration' => [
                30 => [
                    'value' => 200.0,
                    'activity' => $first->getId(),
                    'time' => 1000,
                ],
            ],
            'power' => [
                30 => [
                    'value' => 310.0,
                    'activity' => $second->getId(),
                    'time' => 2000,
                ],
            ],
        ], $this->sorted($this->findBest()));
    }

    public function testPrefersTheEarliestOfEqualEfforts(): void
    {
        $this->addActivity(2000, distance: 80.0);
        $first = $this->addActivity(1000, distance: 80.0);

        $this->assertSame($first->getId(), $this->findBest()['distance'][400]['activity']);
    }

    public function testLeavesOutEffortsFasterThanTheWorldRecord(): void
    {
        $this->addActivity(1000, distance: 43.02, duration: 312.67);
        $this->addActivity(2000, distance: 43.03, duration: 312.66);

        $best = $this->findBest();

        $this->assertSame(43.03, $best['distance'][400]['value']);
        $this->assertSame(312.66, $best['duration'][30]['value']);
    }

    public function testPeriodEndsBeforeItsLimit(): void
    {
        $this->addActivity(999, distance: 70.0);
        $this->addActivity(1000, distance: 90.0);
        $this->addActivity(1999, distance: 80.0);
        $this->addActivity(2000, distance: 70.0);

        $this->assertSame(80.0, $this->findBest(1000, 2000)['distance'][400]['value']);
    }

    public function testSeparatesSportsAndAccounts(): void
    {
        $this->addActivity(1000, distance: 90.0);
        $otherSport = new Sport()->setAccount($this->getDefaultAccount())->setName('Other');
        $this->getEntityManager()->persist($otherSport);
        $this->addActivity(3000, distance: 80.0, sport: $otherSport);

        $reader = $this->reader();
        $account = (int) $this->getDefaultAccount()->getId();

        $this->assertSame(90.0, $this->findBest()['distance'][400]['value']);
        $this->assertSame([], $reader->findBest((int) $this->getEmptyAccount()->getId(), $this->sportId(), BestEffortType::cases()));
        $this->assertSame([
            $this->sportId() => [
                'distance' => 1000,
            ],
            (int) $otherSport->getId() => [
                'distance' => 3000,
            ],
        ], $reader->findLatestTimes($account));
        $this->assertSame([], $reader->findLatestTimes((int) $this->getEmptyAccount()->getId()));
    }

    public function testFindsOnlyTheRequestedTypes(): void
    {
        $this->addActivity(1000, distance: 90.0, duration: 200.0, power: 300.0);

        $this->assertSame(['power'], array_keys($this->reader()->findBest((int) $this->getDefaultAccount()->getId(), $this->sportId(), [BestEffortType::Power])));
    }

    public function testFindsTheTimesOfAllActivitiesOfThePeriodForTheRequestedDistances(): void
    {
        $this->addActivity(999, adjusted: 70.0);
        $this->addActivity(2000, duration: 200.0, adjusted: 90.0);
        $this->addActivity(1000, adjusted: 80.0);
        $this->addActivity(2500, adjusted: 43.02);
        $this->addActivity(3000, adjusted: 70.0);
        $account = (int) $this->getDefaultAccount()->getId();

        $this->assertSame([
            [
                'length' => 400,
                'value' => 80.0,
                'time' => 1000,
            ],
            [
                'length' => 400,
                'value' => 90.0,
                'time' => 2000,
            ],
        ], $this->reader()->findGradeAdjustedTimes($account, $this->sportId(), [400, 800], 1000, 3000));
        $this->assertCount(4, $this->reader()->findGradeAdjustedTimes($account, $this->sportId(), [400]));
        $this->assertSame([], $this->reader()->findGradeAdjustedTimes($account, $this->sportId(), [800]));
    }

    public function testFindsTheShortestGradeAdjustedTime(): void
    {
        $this->addActivity(1000, adjusted: 90.0);
        $this->addActivity(2000, adjusted: 80.0);

        $this->assertSame(80.0, $this->findBest()['adjusted'][400]['value']);
    }

    public function testNoticesActivitiesWithoutBestEfforts(): void
    {
        $account = $this->getDefaultAccount();
        $activity = $this->getActivityForDefaultAccount(distance: 5.0);
        $activity->setTrackdata(
            new Trackdata()->setActivity($activity)->setAccount($account)->setTime([0, 1000])->setDistance([0.0, 5.0])
        );
        $this->getEntityManager()->getRepository(Training::class)->save($activity);
        $this->assertFalse($this->reader()->hasActivitiesWithoutBestEfforts((int) $account->getId()));

        $this->getEntityManager()->createQuery('DELETE ' . BestEffort::class . ' b')->execute();

        $this->assertTrue($this->reader()->hasActivitiesWithoutBestEfforts((int) $account->getId()));
        $this->assertFalse($this->reader()->hasActivitiesWithoutBestEfforts((int) $this->getEmptyAccount()->getId()));
    }

    private function reader(): BestEffortReader
    {
        return self::getContainer()->get(BestEffortReader::class);
    }

    /**
     * @return array<string, array<int, array{value: float, activity: int, time: int}>>
     */
    private function findBest(?int $from = null, ?int $until = null): array
    {
        return $this->reader()->findBest((int) $this->getDefaultAccount()->getId(), $this->sportId(), BestEffortType::cases(), $from, $until);
    }

    /**
     * @param array<string, mixed> $best
     * @return array<string, mixed>
     */
    private function sorted(array $best): array
    {
        ksort($best);

        return $best;
    }

    private function sportId(): int
    {
        return (int) $this->getActivityForDefaultAccount()->getSport()->getId();
    }

    private function addActivity(int $time, ?float $distance = null, ?float $duration = null, ?float $power = null, ?Sport $sport = null, ?float $adjusted = null): Training
    {
        $account = $this->getDefaultAccount();
        $activity = $this->getActivityForDefaultAccount($time);
        if ($sport instanceof Sport) {
            $activity->setSport($sport);
        }

        $this->getEntityManager()->persist($activity);
        $this->getEntityManager()->flush();
        foreach ([[BestEffortType::Distance, 400, $distance], [BestEffortType::Duration, 30, $duration], [BestEffortType::Power, 30, $power], [BestEffortType::GradeAdjusted, 400, $adjusted]] as [$type, $length, $value]) {
            if ($value !== null) {
                $this->getEntityManager()->persist(new BestEffort($activity, $type, $length, $value, $account));
            }
        }

        $this->getEntityManager()->flush();

        return $activity;
    }
}
