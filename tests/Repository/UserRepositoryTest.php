<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Component\Account\BodyValueSorting;
use App\Entity\Account;
use App\Entity\Conf;
use App\Entity\User;
use App\Repository\ConfRepository;
use App\Repository\UserRepository;
use App\Services\Configuration\ConfigurationUpdater;
use App\Services\HeartRateStatisticsUpdater;
use SortDirection;

#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class UserRepositoryTest extends AbstractRepositoryTestCase
{
    protected UserRepository $UserRepository;

    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->UserRepository = $this->getEntityManager()->getRepository(User::class);
        $this->Account = $this->getDefaultAccount();
    }

    public function testEmptyDatabase(): void
    {
        $this->assertNull($this->UserRepository->getCurrentRestingHeartRate(new Account(1_700_000_000)));
        $this->assertNull($this->UserRepository->getCurrentMaximalHeartRate(new Account(1_700_000_000)));
        $this->assertNull($this->UserRepository->getLatestEntryFor(new Account(1_700_000_000)));
        $this->assertEmpty($this->UserRepository->findAllFor(new Account(1_700_000_000)));
    }

    public function testFindPageSortsEveryColumnWithStableOrdering(): void
    {
        $first = new User()->setAccount($this->Account)->setTime(100)->setWeight(9.5)->setSleepDuration(90)->setPulseRest(40)->setPulseMax(100)->setFat(9.5)->setWater(40.0)->setMuscles(10.0)->setNotes('Alpha');
        $second = new User()->setAccount($this->Account)->setTime(200)->setWeight(100.0)->setSleepDuration(600)->setPulseRest(70)->setPulseMax(200)->setFat(20.0)->setWater(60.0)->setMuscles(30.0)->setNotes('Beta');
        $third = clone $second;
        $third->setNotes('Beta');
        foreach ([$first, $second, $third] as $entry) {
            $this->UserRepository->save($entry, $this->Account);
        }

        foreach (BodyValueSorting::cases() as $sort) {
            $this->assertSame([$first, $third], $this->UserRepository->findPageFor($this->Account, $sort, SortDirection::Ascending, 0, 2), $sort->value);
            $this->assertSame([$second], $this->UserRepository->findPageFor($this->Account, $sort, SortDirection::Ascending, 2, 2), $sort->value);
            $this->assertSame([$third, $second, $first], $this->UserRepository->findPageFor($this->Account, $sort, SortDirection::Descending, 0, 3), $sort->value);
        }
        $this->assertSame([], $this->UserRepository->findPageFor($this->getEmptyAccount(), BodyValueSorting::Date, SortDirection::Descending, 0, 20));
    }

    public function testFindBodyValueHistoryForAccountWithLimit(): void
    {
        $this->insertBodyValues($this->Account, 100, 65.2, 50, 15.1, 55.2, 40.3);
        $this->insertBodyValues($this->Account, 200, 66.1, 51, 15.2, 55.3, 40.4);
        $this->insertBodyValues($this->Account, 300, 67.0, 52, 15.3, 55.4, 40.5);
        $this->insertBodyValues($this->getEmptyAccount(), 400, 80.0, 60, 20.0, 50.0, 30.0);

        $this->assertSame([
            [
                'time' => 300,
                'weight' => 67.0,
                'pulseRest' => 52,
            ],
            [
                'time' => 200,
                'weight' => 66.1,
                'pulseRest' => 51,
            ],
        ], $this->UserRepository->findWeightHistoryFor($this->Account, 2));

        $this->assertSame([
            [
                'time' => 300,
                'fat' => 15.3,
                'water' => 55.4,
                'muscles' => 40.5,
            ],
            [
                'time' => 200,
                'fat' => 15.2,
                'water' => 55.3,
                'muscles' => 40.4,
            ],
        ], $this->UserRepository->findBodyCompositionHistoryFor($this->Account, 2));
    }

    public function testFindBodyValueHistorySinceTimestampForAccount(): void
    {
        $this->insertBodyValues($this->Account, 100, 65.2, 50, 15.1, 55.2, 40.3);
        $this->insertBodyValues($this->Account, 200, 66.1, 51, 15.2, 55.3, 40.4);
        $this->insertBodyValues($this->Account, 300, 67.0, 52, 15.3, 55.4, 40.5);
        $this->insertBodyValues($this->getEmptyAccount(), 400, 80.0, 60, 20.0, 50.0, 30.0);

        $this->assertSame([
            [
                'time' => 300,
                'weight' => 67.0,
                'pulseRest' => 52,
            ],
            [
                'time' => 200,
                'weight' => 66.1,
                'pulseRest' => 51,
            ],
        ], $this->UserRepository->findWeightHistorySince($this->Account, 100));

        $this->assertSame([
            [
                'time' => 300,
                'fat' => 15.3,
                'water' => 55.4,
                'muscles' => 40.5,
            ],
            [
                'time' => 200,
                'fat' => 15.2,
                'water' => 55.3,
                'muscles' => 40.4,
            ],
        ], $this->UserRepository->findBodyCompositionHistorySince($this->Account, 100));
    }

    public function testFindBodyValueHistoryReturnsEmptyForAccountWithoutEntries(): void
    {
        $this->assertSame([], $this->UserRepository->findWeightHistoryFor($this->Account, 20));
        $this->assertSame([], $this->UserRepository->findWeightHistorySince($this->Account, 0));
        $this->assertSame([], $this->UserRepository->findBodyCompositionHistoryFor($this->Account, 20));
        $this->assertSame([], $this->UserRepository->findBodyCompositionHistorySince($this->Account, 0));
    }

    public function testFindWeightAtGivenTime(): void
    {
        $this->insertBodyValues($this->Account, 200, 66.1, 51, 15.2, 55.3, 40.4);
        $this->insertBodyValues($this->Account, 300, 67.0, 52, 15.3, 55.4, 40.5);
        $this->insertBodyValues($this->getEmptyAccount(), 250, 80.0, 60, 20.0, 50.0, 30.0);

        $this->assertSame(66.1, $this->UserRepository->findWeightAt($this->Account, 299));
        $this->assertSame(67.0, $this->UserRepository->findWeightAt($this->Account, 300));
        $this->assertSame(66.1, $this->UserRepository->findWeightAt($this->Account, 100));
    }

    public function testFindWeightWithoutBodyValues(): void
    {
        $this->assertNull($this->UserRepository->findWeightAt($this->getEmptyAccount(), 300));
    }

    private function insertBodyValues(
        Account $account,
        int $timestamp,
        ?float $weight,
        ?int $restingHeartRate,
        ?float $fat,
        ?float $water,
        ?float $muscles
    ): void {
        $user = new User()
            ->setTime($timestamp)
            ->setWeight($weight)
            ->setPulseRest($restingHeartRate)
            ->setFat($fat)
            ->setWater($water)
            ->setMuscles($muscles)
            ->setAccount($account);

        $this->UserRepository->save($user, $account);
    }

    protected function insertDataForDefaultAccount(int $heartRateMax, int $heartRateRest, ?int $timestamp = null): User
    {
        $user = new User()
            ->setPulseMax($heartRateMax)
            ->setPulseRest($heartRateRest)
            ->setTime($timestamp ?: time())
            ->setAccount($this->Account);

        $this->UserRepository->save($user, $this->Account);

        return $user;
    }

    public function testCurrentHeartRateStats(): void
    {
        $this->insertDataForDefaultAccount(197, 48);

        $this->assertSame(197, $this->UserRepository->getCurrentMaximalHeartRate($this->Account));
        $this->assertSame(48, $this->UserRepository->getCurrentRestingHeartRate($this->Account));

        /** @var ConfRepository $confRepository */
        $confRepository = $this->getEntityManager()->getRepository(Conf::class);
        $this->assertEquals('197', $confRepository->findForAccountAndKey($this->Account, 'HF_MAX')?->getValue());
        $this->assertEquals('48', $confRepository->findForAccountAndKey($this->Account, 'HF_REST')?->getValue());
    }

    public function testThatZeroesAreIgnored(): void
    {
        $this->insertDataForDefaultAccount(0, 0, time());
        $this->insertDataForDefaultAccount(195, 0, time() - 300);
        $this->insertDataForDefaultAccount(0, 53, time() - 600);
        $this->insertDataForDefaultAccount(200, 60, time() - 900);

        $this->assertSame(195, $this->UserRepository->getCurrentMaximalHeartRate($this->Account));
        $this->assertSame(53, $this->UserRepository->getCurrentRestingHeartRate($this->Account));

        $latestEntry = $this->UserRepository->getLatestEntryFor($this->Account);
        $this->assertInstanceOf(User::class, $latestEntry);
        $this->assertSame(0, $latestEntry->getPulseMax());
        $this->assertSame(0, $latestEntry->getPulseRest());
    }

    public function testRecalculationRestoresDefaultsForAccountWithoutMeasurements(): void
    {
        $account = $this->getEmptyAccount();
        $configurationUpdater = self::getContainer()->get(ConfigurationUpdater::class);
        $configurationUpdater->updateMaximalHeartRate($account, 180);
        $configurationUpdater->updateRestingHeartRate($account, 45);

        $this->assertNull($this->UserRepository->getCurrentMaximalHeartRate($account));
        $this->assertNull($this->UserRepository->getCurrentRestingHeartRate($account));

        self::getContainer()->get(HeartRateStatisticsUpdater::class)->recalculate($account);

        /** @var ConfRepository $repository */
        $repository = $this->getEntityManager()->getRepository(Conf::class);
        $this->assertSame('200', $repository->findForAccountAndKey($account, 'HF_MAX')?->getValue());
        $this->assertSame('60', $repository->findForAccountAndKey($account, 'HF_REST')?->getValue());
    }

    public function testRecalculationUsesLatestMeasurementIndependentlyForEachHeartRate(): void
    {
        $this->insertDataForDefaultAccount(180, 55, 1000000000);
        $this->insertDataForDefaultAccount(190, 0, 1500000000);
        $this->insertDataForDefaultAccount(0, 50, 2000000000);

        $this->assertSame(190, $this->UserRepository->getCurrentMaximalHeartRate($this->Account));
        $this->assertSame(50, $this->UserRepository->getCurrentRestingHeartRate($this->Account));

        $configurationUpdater = self::getContainer()->get(ConfigurationUpdater::class);
        $configurationUpdater->updateMaximalHeartRate($this->Account, 200);
        $configurationUpdater->updateRestingHeartRate($this->Account, 60);

        self::getContainer()->get(HeartRateStatisticsUpdater::class)->recalculate($this->Account);

        /** @var ConfRepository $repository */
        $repository = $this->getEntityManager()->getRepository(Conf::class);
        $this->assertSame('190', $repository->findForAccountAndKey($this->Account, 'HF_MAX')?->getValue());
        $this->assertSame('50', $repository->findForAccountAndKey($this->Account, 'HF_REST')?->getValue());
    }

    public function testHeartRatesAreReadAndUpdatedForTheExplicitAccountOnly(): void
    {
        $this->insertDataForDefaultAccount(196, 54, 1700000000);
        $otherAccount = $this->getEmptyAccount();
        $this->UserRepository->save(new User()
            ->setAccount($otherAccount)
            ->setTime(1700000000)
            ->setPulseMax(183)
            ->setPulseRest(47), $otherAccount);

        $this->assertSame(196, $this->UserRepository->getCurrentMaximalHeartRate($this->Account));
        $this->assertSame(54, $this->UserRepository->getCurrentRestingHeartRate($this->Account));
        $this->assertSame(183, $this->UserRepository->getCurrentMaximalHeartRate($otherAccount));
        $this->assertSame(47, $this->UserRepository->getCurrentRestingHeartRate($otherAccount));

        $configurationUpdater = self::getContainer()->get(ConfigurationUpdater::class);
        $configurationUpdater->updateMaximalHeartRate($this->Account, 200);
        $configurationUpdater->updateRestingHeartRate($this->Account, 60);
        $configurationUpdater->updateMaximalHeartRate($otherAccount, 200);
        $configurationUpdater->updateRestingHeartRate($otherAccount, 60);

        self::getContainer()->get(HeartRateStatisticsUpdater::class)->recalculate($otherAccount);

        /** @var ConfRepository $repository */
        $repository = $this->getEntityManager()->getRepository(Conf::class);
        $this->assertSame('200', $repository->findForAccountAndKey($this->Account, 'HF_MAX')?->getValue());
        $this->assertSame('60', $repository->findForAccountAndKey($this->Account, 'HF_REST')?->getValue());
        $this->assertSame('183', $repository->findForAccountAndKey($otherAccount, 'HF_MAX')?->getValue());
        $this->assertSame('47', $repository->findForAccountAndKey($otherAccount, 'HF_REST')?->getValue());
    }
}
