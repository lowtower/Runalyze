<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\ActivityBulkImportCommand;
use App\Component\Account\TimezoneIds;
use App\Component\Activity\ActivityEquipmentMap;
use App\Component\Activity\ActivityImportReport;
use App\Component\Activity\ActivityImportStatus;
use App\Component\Date\LocalTime;
use App\Entity\Account;
use App\Entity\Equipment;
use App\Entity\EquipmentType;
use App\Entity\Sport;
use App\Entity\Training;
use App\Repository\AccountRepository;
use App\Services\Import\ActivityBulkImporter;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ActivityBulkImportCommandEquipmentTest extends TestCase
{
    private function createCommand(?AccountRepository $accountRepository = null, ?TokenStorageInterface $tokenStorage = null, ?Filesystem $filesystem = null, ?ActivityBulkImporter $importer = null, ?string $dataDirectory = null): ActivityBulkImportCommand
    {
        return new ActivityBulkImportCommand(
            $dataDirectory ?? sys_get_temp_dir(),
            $accountRepository ?? $this->createStub(AccountRepository::class),
            $tokenStorage ?? $this->createStub(TokenStorageInterface::class),
            $filesystem ?? $this->createStub(Filesystem::class),
            $importer ?? $this->createStub(ActivityBulkImporter::class)
        );
    }

    public function testCommandUsesConfiguredDependencies(): void
    {
        $command = $this->createCommand();

        $this->assertSame('runalyze:activity:bulk-import', $command->getName());
    }

    public function testExecuteFailsForUnknownAccount(): void
    {
        $repository = $this->createMock(AccountRepository::class);
        $repository
            ->expects($this->once())
            ->method('loadUserByUsername')
            ->with('unknown-user')
            ->willReturn(null);

        $tester = new CommandTester($this->createCommand($repository));

        $this->assertSame(1, $tester->execute([
            'username' => 'unknown-user',
            'path' => sys_get_temp_dir(),
        ]));
        $this->assertStringContainsString('Unknown User', $tester->getDisplay());
    }

    public function testImportFailureRestoresTokenAndRemovesStagedFiles(): void
    {
        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/bulk-import-test-' . bin2hex(random_bytes(8));
        $filesystem->mkdir($directory . '/source');
        $filesystem->dumpFile($directory . '/source/activity.fit', 'activity');

        $account = $this->createStub(Account::class);
        $account->method('getEquipment')->willReturn(new ArrayCollection());
        $account->method('getDateTimeZone')->willReturn(new DateTimeZone('UTC'));
        $repository = $this->createStub(AccountRepository::class);
        $repository->method('loadUserByUsername')->willReturn($account);

        $tokenStorage = new TokenStorage();
        $previousToken = new UsernamePasswordToken($this->createStub(Account::class), 'main');
        $tokenStorage->setToken($previousToken);

        $importer = $this->createMock(ActivityBulkImporter::class);
        $importer->expects($this->once())
            ->method('import')
            ->willReturnCallback(function (Account $user, array $files) use ($account, $tokenStorage, $directory): never {
                $this->assertSame($account, $user);
                $this->assertSame($account, $tokenStorage->getToken()?->getUser());
                $this->assertCount(1, $files);
                $this->assertSame('activity.fit', basename($files[0]));
                $this->assertStringStartsWith($directory . '/import/bulk-', $files[0]);
                $this->assertSame('activity', file_get_contents($files[0]));

                throw new RuntimeException('Import failed');
            });

        $tester = new CommandTester($this->createCommand($repository, $tokenStorage, $filesystem, $importer, $directory));

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessageIsOrContains('Import failed');
            $tester->execute([
                'username' => 'runner',
                'path' => $directory . '/source',
            ]);
        } finally {
            try {
                $this->assertSame($previousToken, $tokenStorage->getToken());
                $this->assertSame([], glob($directory . '/import/bulk-*'));
                $this->assertFileExists($directory . '/source/activity.fit');
            } finally {
                $filesystem->remove($directory);
            }
        }
    }

    public function testFilesAreImportedInTheTimezoneOfTheAccount(): void
    {
        $repository = $this->createStub(AccountRepository::class);
        $repository->method('loadUserByUsername')
            ->willReturn(new Account(1_700_000_000)->setTimezone(TimezoneIds::idOf('America/New_York')));
        $timezoneDuringImport = null;
        $importer = $this->createStub(ActivityBulkImporter::class);
        $importer->method('import')
            ->willReturnCallback(static function () use (&$timezoneDuringImport): ActivityImportReport {
                $timezoneDuringImport = date_default_timezone_get();

                return new ActivityImportReport();
            });
        $previousTimezone = date_default_timezone_get();

        new CommandTester($this->createCommand($repository, importer: $importer))->execute([
            'username' => 'runner',
            'path' => __DIR__,
        ]);

        $this->assertSame('America/New_York', $timezoneDuringImport);
        $this->assertSame($previousTimezone, date_default_timezone_get());
    }

    public function testCommandKeepsTheOriginalWhenMoveIsOmittedOrTheDestinationIsMissing(): void
    {
        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/bulk-import-test-' . bin2hex(random_bytes(8));
        $source = $directory . '/source';
        $filesystem->dumpFile($source . '/activity.fit', 'original');

        $repository = $this->createStub(AccountRepository::class);
        $repository->method('loadUserByUsername')->willReturn($this->createAccount([]));
        $importer = $this->createStub(ActivityBulkImporter::class);
        $importer->method('import')
            ->willReturnCallback(static function (Account $user, array $files): ActivityImportReport {
                $report = new ActivityImportReport();
                $report->record($files[0], ActivityImportStatus::Imported);

                return $report;
            });

        try {
            $tester = new CommandTester($this->createCommand($repository, new TokenStorage(), $filesystem, $importer, $directory));
            $arguments = [
                'username' => 'tester',
                'path' => $source,
            ];
            $this->assertSame(0, $tester->execute($arguments));
            $this->assertStringNotContainsString('Cant move to', $tester->getDisplay());
            $this->assertSame('original', file_get_contents($source . '/activity.fit'));

            $arguments['--move'] = 'missing';
            $this->assertSame(0, $tester->execute($arguments));
            $this->assertStringContainsString('Cant move to', $tester->getDisplay());
            $this->assertSame('original', file_get_contents($source . '/activity.fit'));
        } finally {
            $filesystem->remove($directory);
        }
    }

    public function testCommandForwardsSportAndMovesOnlyImportedAndDuplicateFiles(): void
    {
        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/bulk-import-test-' . bin2hex(random_bytes(8));
        $source = $directory . '/source';
        $filesystem->mkdir($source . '/done');
        foreach (['a.fit', 'b.fit', 'c.fit'] as $name) {
            $filesystem->dumpFile($source . '/' . $name, $name);
        }

        $repository = $this->createStub(AccountRepository::class);
        $repository->method('loadUserByUsername')->willReturn($this->createAccount([]));
        $importer = $this->createMock(ActivityBulkImporter::class);
        $importer->expects($this->once())
            ->method('import')
            ->willReturnCallback(function (Account $user, array $files, string $sport): ActivityImportReport {
                $this->assertSame('tester', $user->getUsername());
                $this->assertSame('running', $sport);
                $this->assertSame(['a.fit', 'b.fit', 'c.fit'], array_map(basename(...), $files));

                $report = new ActivityImportReport();
                $report->record($files[0], ActivityImportStatus::Imported);
                $report->record($files[1], ActivityImportStatus::Duplicate);
                $report->record($files[2], ActivityImportStatus::Failed);

                return $report;
            });

        try {
            $tester = new CommandTester($this->createCommand($repository, new TokenStorage(), $filesystem, $importer, $directory));
            $this->assertSame(0, $tester->execute([
                'username' => 'tester',
                'path' => $source,
                '--sport' => 'running',
                '--move' => 'done',
            ]));
            $this->assertFileDoesNotExist($source . '/a.fit');
            $this->assertSame('a.fit', file_get_contents($source . '/done/a.fit'));
            $this->assertFileExists($source . '/done/b.fit');
            $this->assertFileExists($source . '/c.fit');
            $this->assertSame([], glob($directory . '/import/bulk-*'));
        } finally {
            $filesystem->remove($directory);
        }
    }

    /**
     * @param Sport[] $sports
     */
    private function createEquipment(
        int $id,
        string $name,
        EquipmentType $type,
        array $sports,
        ?DateTimeImmutable $dateStart = null,
        ?DateTimeImmutable $dateEnd = null
    ): Stub&Equipment {
        $equipment = $this->createStub(Equipment::class);
        $equipment->method('getId')
            ->willReturn($id);
        $equipment->method('getName')
            ->willReturn($name);
        $equipment->method('getType')
            ->willReturn($type);
        $equipment->method('getSport')
            ->willReturn(new ArrayCollection($sports));
        $equipment->method('getDateStart')
            ->willReturn($dateStart);
        $equipment->method('getDateEnd')
            ->willReturn($dateEnd);

        return $equipment;
    }

    private function createEquipmentType(int $id, string $name, int $input): Stub&EquipmentType
    {
        $type = $this->createStub(EquipmentType::class);
        $type->method('getId')
            ->willReturn($id);
        $type->method('getName')
            ->willReturn($name);
        $type->method('getInput')
            ->willReturn($input);

        return $type;
    }

    private function createSport(int $id, string $name = 'Running'): Stub&Sport
    {
        $sport = $this->createStub(Sport::class);
        $sport->method('getId')
            ->willReturn($id);
        $sport->method('getName')
            ->willReturn($name);

        return $sport;
    }

    /**
     * @param Equipment[] $equipment
     */
    private function createAccount(array $equipment): Stub&Account
    {
        $account = $this->createStub(Account::class);
        $account->method('getUsername')
            ->willReturn('tester');
        $account->method('getEquipment')
            ->willReturn(new ArrayCollection($equipment));
        $account->method('getDateTimeZone')
            ->willReturn(new DateTimeZone('UTC'));

        return $account;
    }

    /**
     * Stays a mock: every test that uses it sets expects() on addEquipment.
     */
    private function createTrainingActivity(int $sportId, \DateTime $activityDateTime): MockObject&Training
    {
        $sport = $this->createSport($sportId);

        $activity = $this->createMock(Training::class);
        $activity->method('getSport')
            ->willReturn($sport);
        $activity->method('getDateTime')
            ->willReturn(new LocalTime($activityDateTime->getTimestamp()));

        return $activity;
    }

    public function testMultipleChoiceEquipmentIsSkipped(): void
    {
        $type = $this->createEquipmentType(1, 'Shoes', EquipmentType::CHOICE_MULTIPLE);
        $equipment = $this->createEquipment(100, 'Trail Shoes', $type, [$this->createSport(10)]);
        $map = new ActivityEquipmentMap($this->createAccount([$equipment]), new ActivityImportReport());
        $activity = $this->createTrainingActivity(10, new \DateTime('2026-06-01'));
        $activity->expects($this->never())
            ->method('addEquipment');

        $map->apply($activity, new ActivityImportReport());
    }

    public function testEquipmentIsAvailableOnlyForAssignedSports(): void
    {
        $type = $this->createEquipmentType(1, 'Shoes', EquipmentType::CHOICE_SINGLE);
        $equipment = $this->createEquipment(100, 'Trail Shoes', $type, [$this->createSport(10), $this->createSport(20)]);
        $map = new ActivityEquipmentMap($this->createAccount([$equipment]), new ActivityImportReport());

        foreach ([10, 20, 30] as $sportId) {
            $activity = $this->createTrainingActivity($sportId, new \DateTime('2026-06-01'));
            $activity->expects($sportId === 30 ? $this->never() : $this->once())
                ->method('addEquipment')
                ->with($equipment);
            $map->apply($activity, new ActivityImportReport());
        }
    }

    public function testSetEquipmentIfPossibleAddsNothingWhenNoEquipmentConfiguredForSport(): void
    {
        $map = new ActivityEquipmentMap($this->createAccount([]), new ActivityImportReport());

        $activity = $this->createTrainingActivity(10, new \DateTime('2026-06-01'));
        $activity->expects($this->never())
            ->method('addEquipment');

        $map->apply($activity, new ActivityImportReport());
    }

    public function testSetEquipmentIfPossibleAddsEquipmentWithNoDateRestrictions(): void
    {
        $type = $this->createEquipmentType(1, 'Bike', EquipmentType::CHOICE_SINGLE);
        $sport = $this->createSport(10, 'Cycling');
        $equipment = $this->createEquipment(100, 'Road Bike', $type, [$sport]);

        $account = $this->createAccount([$equipment]);
        $map = new ActivityEquipmentMap($account, new ActivityImportReport());

        $activity = $this->createTrainingActivity(10, new \DateTime('2026-06-01 10:00'));
        $activity->expects($this->once())
            ->method('addEquipment')
            ->with($equipment);

        $map->apply($activity, new ActivityImportReport());
    }

    public function testSetEquipmentIfPossibleAddsEquipmentWhenActivityDateIsWithinRange(): void
    {
        $type = $this->createEquipmentType(1, 'Bike', EquipmentType::CHOICE_SINGLE);
        $sport = $this->createSport(10, 'Cycling');
        $equipment = $this->createEquipment(
            100,
            'Road Bike',
            $type,
            [$sport],
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-12-31')
        );

        $account = $this->createAccount([$equipment]);
        $map = new ActivityEquipmentMap($account, new ActivityImportReport());

        $activity = $this->createTrainingActivity(10, new \DateTime('2026-06-15 08:00'));
        $activity->expects($this->once())
            ->method('addEquipment')
            ->with($equipment);

        $map->apply($activity, new ActivityImportReport());
    }

    public function testSetEquipmentIfPossibleSkipsEquipmentWhenActivityDateIsBeforeRange(): void
    {
        $type = $this->createEquipmentType(1, 'Bike', EquipmentType::CHOICE_SINGLE);
        $sport = $this->createSport(10, 'Cycling');
        $equipment = $this->createEquipment(
            100,
            'Road Bike',
            $type,
            [$sport],
            new DateTimeImmutable('2026-06-01'),
            new DateTimeImmutable('2026-12-31')
        );

        $account = $this->createAccount([$equipment]);
        $map = new ActivityEquipmentMap($account, new ActivityImportReport());

        $activity = $this->createTrainingActivity(10, new \DateTime('2026-01-15 08:00'));
        $activity->expects($this->never())
            ->method('addEquipment');

        $map->apply($activity, new ActivityImportReport());
    }

    public function testSetEquipmentIfPossibleSkipsEquipmentWhenActivityDateIsAfterRange(): void
    {
        $type = $this->createEquipmentType(1, 'Bike', EquipmentType::CHOICE_SINGLE);
        $sport = $this->createSport(10, 'Cycling');
        $equipment = $this->createEquipment(
            100,
            'Road Bike',
            $type,
            [$sport],
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-06-01')
        );

        $account = $this->createAccount([$equipment]);
        $map = new ActivityEquipmentMap($account, new ActivityImportReport());

        $activity = $this->createTrainingActivity(10, new \DateTime('2026-07-15 08:00'));
        $activity->expects($this->never())
            ->method('addEquipment');

        $map->apply($activity, new ActivityImportReport());
    }

    public function testSetEquipmentIfPossibleIncludesActivityOnTheExactEndDate(): void
    {
        $type = $this->createEquipmentType(1, 'Bike', EquipmentType::CHOICE_SINGLE);
        $sport = $this->createSport(10, 'Cycling');
        $equipment = $this->createEquipment(
            100,
            'Road Bike',
            $type,
            [$sport],
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-06-01')
        );

        $account = $this->createAccount([$equipment]);
        $map = new ActivityEquipmentMap($account, new ActivityImportReport());

        $activity = $this->createTrainingActivity(10, new \DateTime('2026-06-01 22:00'));
        $activity->expects($this->once())
            ->method('addEquipment')
            ->with($equipment);

        $map->apply($activity, new ActivityImportReport());
    }

    public function testSetEquipmentIfPossibleSkipsCategoryWhenMultipleMatchesAreAmbiguous(): void
    {
        $type = $this->createEquipmentType(1, 'Shoes', EquipmentType::CHOICE_SINGLE);
        $sport = $this->createSport(10, 'Running');

        $shoesA = $this->createEquipment(100, 'Shoes A', $type, [$sport]);
        $shoesB = $this->createEquipment(101, 'Shoes B', $type, [$sport]);

        $account = $this->createAccount([$shoesA, $shoesB]);
        $map = new ActivityEquipmentMap($account, new ActivityImportReport());

        $activity = $this->createTrainingActivity(10, new \DateTime('2026-06-01 08:00'));
        $activity->expects($this->never())
            ->method('addEquipment');

        $output = new BufferedOutput();
        $map->apply($activity, new ActivityImportReport($output->writeln(...)));

        $this->assertStringContainsString('more than one active equipment found', $output->fetch());
    }

    public function testSetEquipmentIfPossibleAddsMultipleNonAmbiguousCategoriesIndependently(): void
    {
        $shoeType = $this->createEquipmentType(1, 'Shoes', EquipmentType::CHOICE_SINGLE);
        $bikeType = $this->createEquipmentType(2, 'Bike', EquipmentType::CHOICE_SINGLE);
        $sport = $this->createSport(10, 'Triathlon');

        $shoes = $this->createEquipment(100, 'Running Shoes', $shoeType, [$sport]);
        $bike = $this->createEquipment(200, 'Road Bike', $bikeType, [$sport]);

        $account = $this->createAccount([$shoes, $bike]);
        $map = new ActivityEquipmentMap($account, new ActivityImportReport());

        $activity = $this->createTrainingActivity(10, new \DateTime('2026-06-01 08:00'));
        $activity->expects($this->exactly(2))
            ->method('addEquipment');

        $map->apply($activity, new ActivityImportReport());
    }
}
