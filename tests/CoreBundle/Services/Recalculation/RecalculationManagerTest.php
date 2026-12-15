<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Recalculation;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\MockObject\MockObject;
use Runalyze\Bundle\CoreBundle\Component\Account\AccountLocalDate;
use Runalyze\Bundle\CoreBundle\Component\Configuration\GeneralSettingsForm;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Repository\RaceresultRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Bundle\CoreBundle\Services\Configuration\GeneralSettingsUpdater;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Parameter\Application\Timezone;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Component\Security\Core\Authentication\Token\PreAuthenticatedToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class RecalculationManagerTest extends \PHPUnit\Framework\TestCase
{
    protected RecalculationManager $Manager;

    protected Account $Account;

    protected ConfigurationManager $ConfigurationManager;

    protected ConfigurationUpdater $ConfigurationUpdater;

    protected function setUp(): void
    {
        $this->Account = new Account();
        /** @var ConfRepository&MockObject $confRepository */
        $confRepository = $this->getConfRepositoryStub();
        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new PreAuthenticatedToken($this->Account, 'bar'));

        $this->ConfigurationManager = new ConfigurationManager($confRepository, $tokenStorage, new FakeTranslator());
        $list = $this->ConfigurationManager->getList();
        $list->set('data.START_TIME', '0');
        $list->set('data.VO2MAX_FORM', '0');
        $list->set('data.VO2MAX_CORRECTOR', '1.00');
        $list->set('data.BASIC_ENDURANCE', '0');

        $this->ConfigurationUpdater = new ConfigurationUpdater($confRepository, $this->ConfigurationManager);

        $this->Manager = new RecalculationManager(
            $this->ConfigurationManager,
            $this->ConfigurationUpdater,
            $this->getTrainingRepositoryStub(),
            $this->getRaceResultRepositoryStub()
        );
    }

    public function testNoScheduledTasks(): void
    {
        $this->assertSame(0, $this->Manager->getNumberOfScheduledTasksFor($this->Account));

        $this->Manager->runScheduledTasks();

        $this->assertEquals('0', $this->ConfigurationManager->getList($this->Account)->get('data.START_TIME'));
        $this->assertEquals('0', $this->ConfigurationManager->getList($this->Account)->get('data.VO2MAX_FORM'));
        $this->assertEquals('1.00', $this->ConfigurationManager->getList($this->Account)->get('data.VO2MAX_CORRECTOR'));
        $this->assertEquals('0', $this->ConfigurationManager->getList($this->Account)->get('data.BASIC_ENDURANCE'));
    }

    public function testThatMarathonShapeHasToBeCalculatedIfVO2maxShapeIsCalculated(): void
    {
        $this->Manager->scheduleEffectiveVO2maxShapeCalculation($this->Account);

        $this->assertSame(2, $this->Manager->getNumberOfScheduledTasksFor($this->Account));
    }

    public function testVO2maxShapeCanBeScheduledWithoutMarathonShape(): void
    {
        $this->Manager->scheduleVO2maxShapeCalculation($this->Account);
        $this->Manager->scheduleVO2maxShapeCalculation($this->Account);

        $this->assertSame(1, $this->Manager->getNumberOfScheduledTasksFor($this->Account));

        $this->Manager->runScheduledTasks();

        $this->assertSame('42', $this->ConfigurationManager->getList($this->Account)->get('data.VO2MAX_FORM'));
        $this->assertSame('0', $this->ConfigurationManager->getList($this->Account)->get('data.BASIC_ENDURANCE'));
    }

    public function testDependentSchedulingUsesUpdatedCorrectionFactorAndShape(): void
    {
        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->once())
            ->method('calculateVO2maxShape')
            ->willReturn(42.0);
        $repository->expects($this->once())
            ->method('calculateMarathonShape')
            ->with($this->Account, $this->anything(), 35.7, $this->anything(), $this->anything(), $this->anything())
            ->willReturn(68);

        $manager = new RecalculationManager(
            $this->ConfigurationManager,
            $this->ConfigurationUpdater,
            $repository,
            $this->getRaceResultRepositoryStub()
        );
        $manager->scheduleMarathonShapeCalculation($this->Account);
        $manager->scheduleVO2maxShapeCalculation($this->Account);
        $manager->scheduleEffectiveVO2maxShapeCalculation($this->Account);
        $manager->scheduleEffectiveVO2maxCorrectionFactorCalculation($this->Account);

        $this->assertSame(3, $manager->getNumberOfScheduledTasksFor($this->Account));

        $manager->runScheduledTasks();

        $this->assertSame('35.7', $this->ConfigurationManager->getList($this->Account)->get('data.VO2MAX_FORM'));
        $this->assertSame('68', $this->ConfigurationManager->getList($this->Account)->get('data.BASIC_ENDURANCE'));
    }

    public function testThatTasksAreNotScheduledMultipleTimes(): void
    {
        $this->Manager->scheduleStartTimeCalculation($this->Account);
        $this->Manager->scheduleStartTimeCalculation($this->Account);
        $this->Manager->scheduleMarathonShapeCalculation($this->Account);
        $this->Manager->scheduleMarathonShapeCalculation($this->Account);
        $this->Manager->scheduleMarathonShapeCalculation($this->Account);

        $this->assertSame(2, $this->Manager->getNumberOfScheduledTasksFor($this->Account));
    }

    public function testThatResultsOfTasksAreForwardedToConfiguration(): void
    {
        $this->Manager->scheduleEffectiveVO2maxShapeCalculation($this->Account);
        $this->Manager->scheduleMarathonShapeCalculation($this->Account);
        $this->Manager->scheduleStartTimeCalculation($this->Account);
        $this->Manager->scheduleEffectiveVO2maxCorrectionFactorCalculation($this->Account);

        $this->assertSame(4, $this->Manager->getNumberOfScheduledTasksFor($this->Account));

        $this->Manager->runScheduledTasks();

        $this->assertEquals('123456789', $this->ConfigurationManager->getList($this->Account)->get('data.START_TIME'));
        $this->assertEquals('35.7', $this->ConfigurationManager->getList($this->Account)->get('data.VO2MAX_FORM'));
        $this->assertEquals('0.85', $this->ConfigurationManager->getList($this->Account)->get('data.VO2MAX_CORRECTOR'));
        $this->assertEquals('68', $this->ConfigurationManager->getList($this->Account)->get('data.BASIC_ENDURANCE'));
    }

    public function testAccountLocalDateUsesTheAccountTimezoneAcrossCalendarBoundaries(): void
    {
        $instant = new DateTimeImmutable('2025-01-01T12:30:00+00:00');

        $this->Account->setTimezone(Timezone::AUCKLAND);
        $this->assertSame('2025-01-02T00:00:00+00:00', AccountLocalDate::fromInstant($this->Account, $instant)->format(DATE_ATOM));

        $this->Account->setTimezone(Timezone::LOS_ANGELES);
        $this->assertSame('2025-01-01T00:00:00+00:00', AccountLocalDate::fromInstant($this->Account, $instant)->format(DATE_ATOM));

        $instant = new DateTimeImmutable('2025-07-01T22:30:00+00:00');
        $this->Account->setTimezone(Timezone::BERLIN);
        $this->assertSame('2025-07-02T23:59:59+00:00', AccountLocalDate::fromInstant($this->Account, $instant)->setTime(23, 59, 59)->format(DATE_ATOM));
    }

    public function testShapeCalculationsUseTheAccountLocalEndOfDay(): void
    {
        $this->Account->setTimezone(Timezone::AUCKLAND);
        $localDate = new DateTimeImmutable('now', new DateTimeZone('Pacific/Auckland'))->format('Y-m-d');
        $timestamp = new DateTimeImmutable($localDate . ' 23:59:59', new DateTimeZone('UTC'))->getTimestamp();

        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->once())
            ->method('calculateVO2maxShape')
            ->with($this->Account, $this->anything(), $this->anything(), $timestamp)
            ->willReturn(42.0);
        $repository->expects($this->once())
            ->method('calculateMarathonShape')
            ->with($this->Account, $this->anything(), $this->anything(), $this->anything(), $timestamp, $this->anything())
            ->willReturn(68);

        $manager = new RecalculationManager(
            $this->ConfigurationManager,
            $this->ConfigurationUpdater,
            $repository,
            $this->getRaceResultRepositoryStub()
        );

        $manager->scheduleEffectiveVO2maxShapeCalculation($this->Account);
        $manager->runScheduledTasks();

        $this->assertSame('42', $this->ConfigurationManager->getList($this->Account)->get('data.VO2MAX_FORM'));
        $this->assertSame('68', $this->ConfigurationManager->getList($this->Account)->get('data.BASIC_ENDURANCE'));
    }

    public function testTrimpMaximaUseConfiguredTimeConstantsAndAreScheduledOnce(): void
    {
        $configuration = $this->ConfigurationManager->getList($this->Account);
        $configuration->set('trimp.ATL_DAYS', '5');
        $configuration->set('trimp.CTL_DAYS', '9');

        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->once())
            ->method('findDailyTrimpForAccount')
            ->with($this->Account)
            ->willReturn([
                [
                    'day' => '2025-01-01',
                    'trimp' => 90.0,
                ],
                [
                    'day' => '2025-01-02',
                    'trimp' => 60.0,
                ],
            ]);

        $manager = new RecalculationManager(
            $this->ConfigurationManager,
            $this->ConfigurationUpdater,
            $repository,
            $this->getRaceResultRepositoryStub()
        );
        $manager->scheduleTrimpMaximaCalculation($this->Account);
        $manager->scheduleTrimpMaximaCalculation($this->Account);

        $this->assertSame(1, $manager->getNumberOfScheduledTasksFor($this->Account));

        $manager->runScheduledTasks();

        $this->assertSame('40', $configuration->get('data.MAX_ATL'));
        $this->assertSame('26', $configuration->get('data.MAX_CTL'));
        $this->assertSame('90', $configuration->get('data.MAX_TRIMP'));
        $this->assertSame(0, $manager->getNumberOfScheduledTasksFor($this->Account));
    }

    public function testGeneralSettingsRecalculatePerformanceValuesOnceAfterPersistence(): void
    {
        $configuration = $this->ConfigurationManager->getList($this->Account);
        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->once())
            ->method('calculateVO2maxShape')
            ->with($this->Account, $this->anything(), $this->anything(), $this->anything())
            ->willReturnCallback(function () use ($configuration): float {
                $this->assertSame('14', $configuration->get('vo2max.VO2MAX_DAYS'));
                $this->assertSame('0.85', $configuration->get('vo2max.VO2MAX_MANUAL_CORRECTOR'));

                return 42.0;
            });
        $repository->expects($this->once())
            ->method('calculateMarathonShape')
            ->with($this->Account, $this->anything(), 35.7, $this->anything(), $this->anything(), $this->anything())
            ->willReturn(68);
        $repository->expects($this->once())
            ->method('findDailyTrimpForAccount')
            ->with($this->Account)
            ->willReturn([
                [
                    'day' => '2025-01-01',
                    'trimp' => 90.0,
                ],
                [
                    'day' => '2025-01-02',
                    'trimp' => 60.0,
                ],
            ]);

        $manager = new RecalculationManager(
            $this->ConfigurationManager,
            $this->ConfigurationUpdater,
            $repository,
            $this->getRaceResultRepositoryStub()
        );
        $updater = new GeneralSettingsUpdater($this->ConfigurationManager, $manager, new FakeTranslator());
        $form = GeneralSettingsForm::fromConfiguration($configuration, [], function (string $category, string $key, string $value): void {
            $this->ConfigurationUpdater->updateInCategoryConfiguration($this->Account, $category, $key, $value);
        });
        $settings = [
            'VO2MAX_DAYS' => 14,
            'VO2MAX_MANUAL_CORRECTOR' => 0.85,
            'BE_MIN_KM_FOR_LONGJOG' => 15,
            'ATL_DAYS' => 5,
            'CTL_DAYS' => 9,
        ];

        $result = $updater->apply($this->Account, $form, $settings);

        $this->assertSame(ReloadFlag::ALL, $result['reload_flag']);
        $this->assertSame('35.7', $configuration->get('data.VO2MAX_FORM'));
        $this->assertSame('68', $configuration->get('data.BASIC_ENDURANCE'));
        $this->assertSame('40', $configuration->get('data.MAX_ATL'));
        $this->assertSame('26', $configuration->get('data.MAX_CTL'));
        $this->assertSame('90', $configuration->get('data.MAX_TRIMP'));
        $this->assertSame('15', $configuration->get('basic-endurance.BE_MIN_KM_FOR_LONGJOG'));
        $this->assertCount(4, $result['messages']);
        $this->assertSame(0, $manager->getNumberOfScheduledTasksFor($this->Account));

        $unchanged = $updater->apply($this->Account, $form, $settings);

        $this->assertSame(ReloadFlag::NONE, $unchanged['reload_flag']);
        $this->assertSame([], $unchanged['messages']);
    }

    public function testThatStartTimeCanBeUpdatedWithoutFullRecalculation(): void
    {
        $this->Manager->addStartTimeCheck($this->Account, 100000000, false);
        $this->Manager->runScheduledTasks();

        $this->assertEquals('100000000', $this->ConfigurationManager->getList($this->Account)->get('data.START_TIME'));
    }

    public function testZeroTimestampDoesNotReplaceKnownStartTime(): void
    {
        $this->ConfigurationUpdater->updateStartTime($this->Account, 100000000);

        $this->Manager->addStartTimeCheck($this->Account, 0, false);
        $this->Manager->runScheduledTasks();

        $this->assertSame(100000000, $this->ConfigurationManager->getList($this->Account)->getData()->getStartTime());
    }

    public function testThatNewStartTimeAboveCurrentValueDoesNotChangeAnything(): void
    {
        $this->ConfigurationUpdater->updateStartTime($this->Account, 100000000);

        $this->Manager->addStartTimeCheck($this->Account, 123456789, false);
        $this->Manager->addStartTimeCheck($this->Account, 154321000, false);
        $this->Manager->runScheduledTasks();

        $this->assertEquals('100000000', $this->ConfigurationManager->getList($this->Account)->get('data.START_TIME'));
    }

    public function testMultipleStartTimeUpdates(): void
    {
        $this->ConfigurationUpdater->updateStartTime($this->Account, 100000000);

        $this->Manager->addStartTimeCheck($this->Account, 123456789, false);
        $this->Manager->addStartTimeCheck($this->Account, 154321000, false);
        $this->Manager->addStartTimeCheck($this->Account, 98765432, false);
        $this->Manager->addStartTimeCheck($this->Account, 23456789, false);
        $this->Manager->runScheduledTasks();

        $this->assertEquals('23456789', $this->ConfigurationManager->getList($this->Account)->get('data.START_TIME'));
    }

    public function testThatStartTimeIsNotChangedIfRemovedActivityIsTooNew(): void
    {
        $this->ConfigurationUpdater->updateStartTime($this->Account, 100000000);

        $this->Manager->addStartTimeCheck($this->Account, 100000001, true);
        $this->Manager->runScheduledTasks();

        $this->assertEquals('100000000', $this->ConfigurationManager->getList($this->Account)->get('data.START_TIME'));
    }

    public function testThatStartTimeIsChangedIfRemovedActivityWasTheOldestOne(): void
    {
        $this->ConfigurationUpdater->updateStartTime($this->Account, 100000000);

        $this->Manager->addStartTimeCheck($this->Account, 100000000, true);
        $this->Manager->runScheduledTasks();

        $this->assertEquals('123456789', $this->ConfigurationManager->getList($this->Account)->get('data.START_TIME'));
    }

    protected function getAccountStub(): Account
    {
        $account = $this->createStub(Account::class);
        $account
            ->method('getId')
            ->willReturn(1);

        return $account;
    }

    protected function getTrainingRepositoryStub(): TrainingRepository
    {
        $repository = $this->createStub(TrainingRepository::class);
        $repository
            ->method('getStartTime')
            ->willReturn(123456789);
        $repository
            ->method('calculateVO2maxShape')
            ->willReturn(42.0);
        $repository
            ->method('calculateMarathonShape')
            ->willReturn(68);

        return $repository;
    }

    protected function getRaceResultRepositoryStub(): RaceresultRepository
    {
        $repository = $this->createStub(RaceresultRepository::class);
        $repository
            ->method('getEffectiveVO2maxCorrectionFactor')
            ->willReturn(0.85);

        return $repository;
    }

    protected function getConfRepositoryStub(): ConfRepository
    {
        $repository = $this->createStub(ConfRepository::class);
        $repository
            ->method('findForAccount')
            ->willReturn([]);
        $repository
            ->method('findForAccountAndKey')
            ->willReturn(null);

        return $repository;
    }
}
