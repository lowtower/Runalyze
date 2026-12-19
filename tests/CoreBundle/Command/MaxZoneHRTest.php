<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Command;

use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Command\ActivityBulkImportCommand;
use Runalyze\Bundle\CoreBundle\Command\MaxZoneHR;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Conf;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Entity\User;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityContextAdapterFactory;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityDataContainerFilter;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityDataContainerToActivityContextConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\FileImporter;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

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
}

final class ActivityBulkImportCommandAdditionalTest extends TestCase
{
    private function createCommand(?UserRepository $userRepository = null): ActivityBulkImportCommand
    {
        return new ActivityBulkImportCommand(
            sys_get_temp_dir(),
            $this->createStub(AccountRepository::class),
            $this->createStub(TrainingRepository::class),
            $this->createStub(ConfRepository::class),
            $userRepository ?? $this->createStub(UserRepository::class),
            $this->createStub(TokenStorageInterface::class),
            $this->createStub(Filesystem::class),
            $this->createStub(FileImporter::class),
            $this->createStub(ActivityDataContainerFilter::class),
            $this->createStub(ActivityDataContainerToActivityContextConverter::class),
            $this->createStub(ActivityContextAdapterFactory::class),
            $this->createStub(ConfigurationManager::class)
        );
    }

    private function invokeCheckStoreMaxZoneHR(
        ActivityBulkImportCommand $command,
        Account $account,
        BufferedOutput $output,
        MaxZoneHR $maxZoneHR
    ): void {
        $method = new \ReflectionMethod(ActivityBulkImportCommand::class, 'checkStoreMaxZoneHR');
        $method->invoke($command, $account, $output, $maxZoneHR);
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

    public function testCheckStoreMaxZoneHRDoesNothingWhenNoPreviousUserEntryExists(): void
    {
        // Stays a mock: it has an expectation (never)
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('getLatestEntryFor')
            ->willReturn(null);
        $userRepository->expects($this->never())->method('save');

        $command = $this->createCommand($userRepository);

        $account = $this->createStub(Account::class);
        $maxZoneHR = $this->createMaxZoneHRWithValues(190, 1_700_000_000);

        $this->invokeCheckStoreMaxZoneHR($command, $account, new BufferedOutput(), $maxZoneHR);
    }

    public function testCheckStoreMaxZoneHRDoesNothingWhenPulseIsUnchanged(): void
    {
        // Stays a mock: it has an expectation (never)
        $oldUser = $this->createMock(User::class);
        $oldUser->method('getPulseMax')
            ->willReturn(190);
        $oldUser->expects($this->never())->method('copyForNewEntry');

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('getLatestEntryFor')
            ->willReturn($oldUser);
        $userRepository->expects($this->never())->method('save');

        $command = $this->createCommand($userRepository);

        $account = $this->createStub(Account::class);
        $maxZoneHR = $this->createMaxZoneHRWithValues(190, 1_700_000_000);

        $this->invokeCheckStoreMaxZoneHR($command, $account, new BufferedOutput(), $maxZoneHR);
    }

    public function testCheckStoreMaxZoneHRDoesNothingWithoutTimestamp(): void
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->expects($this->never())->method('getLatestEntryFor');
        $userRepository->expects($this->never())->method('save');

        $this->invokeCheckStoreMaxZoneHR(
            $this->createCommand($userRepository),
            new Account(1_700_000_000),
            new BufferedOutput(),
            $this->createMaxZoneHRWithValues(200, null)
        );
    }

    public function testCheckStoreMaxZoneHRCopiesAndSavesNewUserWhenPulseDiffers(): void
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

        $command = $this->createCommand($userRepository);
        $maxZoneHR = $this->createMaxZoneHRWithValues(200, 1_700_000_000);

        $output = new BufferedOutput();
        $this->invokeCheckStoreMaxZoneHR($command, $account, $output, $maxZoneHR);

        $this->assertSame(190, $oldUser->getPulseMax());
        $this->assertSame(1_600_000_000, $oldUser->getTime());
        $this->assertSame(480, $oldUser->getSleepDuration());
        $this->assertSame('Previous entry', $oldUser->getNotes());
        $this->assertStringContainsString('Max heart-rate of user is changed from 190 to 200', $output->fetch());
    }

    private function setMoveFolderOn(ActivityBulkImportCommand $command, ?string $moveFolder): void
    {
        $property = new \ReflectionProperty(ActivityBulkImportCommand::class, 'moveFolder');
        $property->setValue($command, $moveFolder);
    }

    private function invokeMoveFile(
        ActivityBulkImportCommand $command,
        string $path,
        string $importedFilename,
        BufferedOutput $output
    ): void {
        $method = new \ReflectionMethod(ActivityBulkImportCommand::class, 'moveFile');
        $method->invoke($command, $path, $importedFilename, $output);
    }

    public function testMoveFileDoesNothingWhenMoveFolderOptionWasNotSet(): void
    {
        $tempDirectory = sys_get_temp_dir() . '/bulk-import-movefile-test-' . bin2hex(random_bytes(8));
        mkdir($tempDirectory, 0777, true);

        try {
            $filePath = $tempDirectory . '/activity.fit';
            file_put_contents($filePath, 'dummy');

            $command = $this->createCommand();
            $this->setMoveFolderOn($command, null);

            $this->invokeMoveFile($command, $tempDirectory, 'activity.fit', new BufferedOutput());

            $this->assertFileExists($filePath, 'File must remain in place when --move was not used.');
        } finally {
            new Filesystem()->remove($tempDirectory);
        }
    }

    public function testMoveFileMovesFileIntoConfiguredSubfolder(): void
    {
        $tempDirectory = sys_get_temp_dir() . '/bulk-import-movefile-test-' . bin2hex(random_bytes(8));
        mkdir($tempDirectory, 0777, true);
        mkdir($tempDirectory . '/imported', 0777, true);

        try {
            $filePath = $tempDirectory . '/activity.fit';
            file_put_contents($filePath, 'dummy content');

            $command = $this->createCommand();
            $this->setMoveFolderOn($command, 'imported');

            $this->invokeMoveFile($command, $tempDirectory, 'activity.fit', new BufferedOutput());

            $this->assertFileDoesNotExist($filePath);
            $this->assertFileExists($tempDirectory . '/imported/activity.fit');
            $this->assertSame('dummy content', file_get_contents($tempDirectory . '/imported/activity.fit'));
        } finally {
            new Filesystem()->remove($tempDirectory);
        }
    }

    public function testMoveFileWritesErrorWhenTargetSubfolderDoesNotExist(): void
    {
        $tempDirectory = sys_get_temp_dir() . '/bulk-import-movefile-test-' . bin2hex(random_bytes(8));
        mkdir($tempDirectory, 0777, true);

        try {
            $filePath = $tempDirectory . '/activity.fit';
            file_put_contents($filePath, 'dummy content');

            $command = $this->createCommand();
            $this->setMoveFolderOn($command, 'imported');

            $output = new BufferedOutput();

            set_error_handler(static fn (): bool => true, E_WARNING);

            try {
                $this->invokeMoveFile($command, $tempDirectory, 'activity.fit', $output);
            } finally {
                restore_error_handler();
            }

            $this->assertFileExists($filePath, 'The file must remain at its original location since the move failed.');
            $this->assertStringContainsString('Cant move to', $output->fetch());
        } finally {
            new Filesystem()->remove($tempDirectory);
        }
    }
}
