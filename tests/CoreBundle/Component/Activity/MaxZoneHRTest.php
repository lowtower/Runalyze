<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityImportReport;
use Runalyze\Bundle\CoreBundle\Component\Activity\MaxZoneHR;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Conf;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Entity\User;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Symfony\Component\Console\Output\BufferedOutput;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class MaxZoneHRTest extends TestCase
{
    private function createMaxZoneHRWithImportFlag(bool $import): MaxZoneHR
    {
        $account = new Account(1_700_000_000);
        $repository = $this->createStub(ConfRepository::class);
        $repository->method('findForAccountAndKey')
            ->willReturn(new Conf()->setValue($import ? 'true' : 'false'));

        return new MaxZoneHR($account, $repository);
    }

    private function createMainSportActivity(bool $isMain): Stub&Training
    {
        $sport = $this->createStub(Sport::class);
        $sport->method('isMain')
            ->willReturn($isMain);

        $activity = $this->createStub(Training::class);
        $activity->method('getSport')
            ->willReturn($sport);

        return $activity;
    }

    private function createContainer(?int $maxHeartRateUser, ?int $timestamp): ActivityDataContainer
    {
        $container = new ActivityDataContainer();
        $container->ActivityData->MaxHeartRateUser = $maxHeartRateUser;
        $container->Metadata->setTimestamp($timestamp);

        return $container;
    }

    public function testIsCollectedIsFalseInitially(): void
    {
        $maxZoneHR = $this->createMaxZoneHRWithImportFlag(true);

        $this->assertFalse($maxZoneHR->isCollected());
        $this->assertSame(0, $maxZoneHR->MaxHR);
        $this->assertNull($maxZoneHR->Time);
    }

    public function testMissingImportConfigurationDisablesCollection(): void
    {
        $account = new Account(1_700_000_000);
        $repository = $this->createMock(ConfRepository::class);
        $repository
            ->expects($this->once())
            ->method('findForAccountAndKey')
            ->with($account, 'IMPORT_MAX_HR_USER')
            ->willReturn(null);

        $maxZoneHR = new MaxZoneHR($account, $repository);
        $maxZoneHR->collect($this->createMainSportActivity(true), $this->createContainer(190, 1_700_000_000));

        $this->assertFalse($maxZoneHR->isCollected());
    }

    public function testCollectDoesNothingWhenImportIsDisabled(): void
    {
        $maxZoneHR = $this->createMaxZoneHRWithImportFlag(false);

        $activity = $this->createMainSportActivity(true);
        $container = $this->createContainer(190, 1_700_000_000);

        $maxZoneHR->collect($activity, $container);

        $this->assertFalse($maxZoneHR->isCollected());
        $this->assertSame(0, $maxZoneHR->MaxHR);
    }

    public function testCollectDoesNothingWhenActivityHasNoGetSportMethod(): void
    {
        $maxZoneHR = $this->createMaxZoneHRWithImportFlag(true);

        $activity = new \stdClass();
        $container = $this->createContainer(190, 1_700_000_000);

        $maxZoneHR->collect($activity, $container);

        $this->assertFalse($maxZoneHR->isCollected());
    }

    public function testCollectDoesNothingWhenSportIsNotMain(): void
    {
        $maxZoneHR = $this->createMaxZoneHRWithImportFlag(true);

        $activity = $this->createMainSportActivity(false);
        $container = $this->createContainer(190, 1_700_000_000);

        $maxZoneHR->collect($activity, $container);

        $this->assertFalse($maxZoneHR->isCollected());
    }

    public function testCollectDoesNothingWhenMaxHeartRateUserIsNotSet(): void
    {
        $maxZoneHR = $this->createMaxZoneHRWithImportFlag(true);

        $activity = $this->createMainSportActivity(true);
        $container = $this->createContainer(null, 1_700_000_000);

        $maxZoneHR->collect($activity, $container);

        $this->assertFalse($maxZoneHR->isCollected());
    }

    public function testCollectStoresHeartRateAndTimestampWhenAllConditionsAreMet(): void
    {
        $maxZoneHR = $this->createMaxZoneHRWithImportFlag(true);

        $activity = $this->createMainSportActivity(true);
        $container = $this->createContainer(195, 1_700_000_000);

        $maxZoneHR->collect($activity, $container);

        $this->assertTrue($maxZoneHR->isCollected());
        $this->assertSame(195, $maxZoneHR->MaxHR);
        $this->assertSame(1_700_000_000, $maxZoneHR->Time);
    }

    public function testMissingMetadataTimestampUsesConvertedActivityTime(): void
    {
        $maxZoneHR = $this->createMaxZoneHRWithImportFlag(true);
        $activity = $this->createMainSportActivity(true);
        $activity->method('getTime')->willReturn(1_700_000_000);

        $maxZoneHR->collect($activity, $this->createContainer(195, null));

        $this->assertSame(195, $maxZoneHR->MaxHR);
        $this->assertSame(1_700_000_000, $maxZoneHR->Time);
    }

    public function testExplicitZeroTimestampIsNotReplacedByActivityTime(): void
    {
        $maxZoneHR = $this->createMaxZoneHRWithImportFlag(true);
        $activity = $this->createMainSportActivity(true);
        $activity->method('getTime')->willReturn(1_700_000_000);

        $maxZoneHR->collect($activity, $this->createContainer(195, 0));

        $this->assertSame(0, $maxZoneHR->Time);
    }

    public function testCannotCollectHeartRateWithoutAnyTimestamp(): void
    {
        $maxZoneHR = $this->createMaxZoneHRWithImportFlag(true);
        $sport = $this->createStub(Sport::class);
        $sport->method('isMain')->willReturn(true);
        $activity = new readonly class($sport) {
            public function __construct(
                private Sport $sport
            ) {}

            public function getSport(): Sport
            {
                return $this->sport;
            }
        };

        $maxZoneHR->collect($activity, $this->createContainer(195, null));

        $this->assertFalse($maxZoneHR->isCollected());
        $this->assertNull($maxZoneHR->Time);
    }

    public function testCollectKeepsOnlyTheHighestHeartRateAcrossMultipleCalls(): void
    {
        $maxZoneHR = $this->createMaxZoneHRWithImportFlag(true);
        $activity = $this->createMainSportActivity(true);

        $maxZoneHR->collect($activity, $this->createContainer(180, 1_700_000_000));
        $maxZoneHR->collect($activity, $this->createContainer(200, 1_700_100_000));
        $maxZoneHR->collect($activity, $this->createContainer(190, 1_700_200_000));

        $this->assertSame(200, $maxZoneHR->MaxHR);
        $this->assertSame(1_700_100_000, $maxZoneHR->Time);
    }

    /**
     * The comment on MaxZoneHR::$Time says "timestamp of the first
     * highest HR". Since the production condition is a strict `>` (not
     * `>=`), a second activity with an EQUAL (not higher) heart rate must
     * NOT overwrite the timestamp of the first occurrence.
     */
    public function testCollectKeepsTimestampOfTheFirstOccurrenceWhenHeartRatesAreEqual(): void
    {
        $maxZoneHR = $this->createMaxZoneHRWithImportFlag(true);
        $activity = $this->createMainSportActivity(true);

        $maxZoneHR->collect($activity, $this->createContainer(200, 1_700_000_000));
        $maxZoneHR->collect($activity, $this->createContainer(200, 1_700_999_999));

        $this->assertSame(200, $maxZoneHR->MaxHR);
        $this->assertSame(1_700_000_000, $maxZoneHR->Time);
    }

    private function createMaxZoneHRWithValues(int $maxHR, ?int $time): MaxZoneHR
    {
        $repository = $this->createStub(ConfRepository::class);
        $repository->method('findForAccountAndKey')
            ->willReturn(new Conf()->setValue('true'));
        $instance = new MaxZoneHR(new Account(1_700_000_000), $repository);

        $instance->MaxHR = $maxHR;
        $instance->Time = $time;

        return $instance;
    }

    public function testStoreIfChangedDoesNothingWhenNoPreviousUserEntryExists(): void
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('getLatestEntryFor')
            ->willReturn(null);
        $userRepository->expects($this->never())->method('save');

        $account = $this->createStub(Account::class);
        $maxZoneHR = $this->createMaxZoneHRWithValues(190, 1_700_000_000);

        $maxZoneHR->storeIfChanged($account, $userRepository, new ActivityImportReport());
    }

    public function testStoreIfChangedDoesNothingWhenPulseIsUnchanged(): void
    {
        $oldUser = $this->createMock(User::class);
        $oldUser->method('getPulseMax')
            ->willReturn(190);
        $oldUser->expects($this->never())->method('copyForNewEntry');

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('getLatestEntryFor')
            ->willReturn($oldUser);
        $userRepository->expects($this->never())->method('save');

        $account = $this->createStub(Account::class);
        $maxZoneHR = $this->createMaxZoneHRWithValues(190, 1_700_000_000);

        $maxZoneHR->storeIfChanged($account, $userRepository, new ActivityImportReport());
    }

    public function testStoreIfChangedDoesNothingWithoutTimestamp(): void
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->expects($this->never())->method('getLatestEntryFor');
        $userRepository->expects($this->never())->method('save');

        $this->createMaxZoneHRWithValues(200, null)
            ->storeIfChanged(new Account(1_700_000_000), $userRepository, new ActivityImportReport());
    }

    public function testStoreIfChangedCopiesAndSavesNewUserWhenPulseDiffers(): void
    {
        $account = new Account(1_700_000_000);
        $oldUser = new User()
            ->setAccount($account)
            ->setTime(1_600_000_000)
            ->setPulseMax(190)
            ->setPulseRest(50)
            ->setWeight(80.0)
            ->setFat(20.0)
            ->setMuscles(40.0)
            ->setWater(55.0)
            ->setSleepDuration(480)
            ->setNotes('Previous entry');

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('getLatestEntryFor')
            ->willReturn($oldUser);
        $userRepository->expects($this->once())->method('save')
            ->with($this->callback(function (User $newUser) use ($account, $oldUser): bool {
                $this->assertNotSame($oldUser, $newUser);
                $this->assertSame($account, $newUser->getAccount());
                $this->assertNull($newUser->getId());
                $this->assertSame(1_700_000_000, $newUser->getTime());
                $this->assertSame(200, $newUser->getPulseMax());
                $this->assertSame(50, $newUser->getPulseRest());
                $this->assertSame(80.0, $newUser->getWeight());
                $this->assertSame(20.0, $newUser->getFat());
                $this->assertSame(40.0, $newUser->getMuscles());
                $this->assertSame(55.0, $newUser->getWater());
                $this->assertNull($newUser->getSleepDuration());
                $this->assertSame('New max pulse is set while importing main-sports activity.', $newUser->getNotes());

                return true;
            }), $account);

        $maxZoneHR = $this->createMaxZoneHRWithValues(200, 1_700_000_000);

        $output = new BufferedOutput();
        $maxZoneHR->storeIfChanged($account, $userRepository, new ActivityImportReport($output->writeln(...)));

        $this->assertSame(190, $oldUser->getPulseMax());
        $this->assertSame(1_600_000_000, $oldUser->getTime());
        $this->assertSame(480, $oldUser->getSleepDuration());
        $this->assertSame('Previous entry', $oldUser->getNotes());
        $this->assertStringContainsString('Max heart-rate of user is changed from 190 to 200', $output->fetch());
    }
}
