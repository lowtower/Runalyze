<?php

declare(strict_types=1);

namespace App\Tests\EntityListener;

use App\Component\Account\Gender;
use App\Component\Account\TimezoneIds;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Date\LocalTime;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Route;
use App\Entity\Sport;
use App\Entity\Training;
use App\EntityListener\ActivityListener;
use App\Repository\EquipmentRepository;
use App\Repository\SportRepository;
use App\Repository\UserRepository;
use App\Services\Activity\HeartRateEnergyModelFactory;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Import\TimezoneLookup;
use App\Services\Recalculation\RecalculationManager;
use App\Tests\Fake\FakeTranslator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[Group('default')]
final class ActivityListenerTest extends TestCase
{
    #[DataProvider('timezones')]
    public function testPeriodOfTheVO2maxShapeEndsAtTheLocalTimeOfTheAccount(string $timezone, int $expectedRecalculations): void
    {
        $account = new Account(1_700_000_000)->setTimezone(TimezoneIds::idOf($timezone));
        $oldTime = LocalTime::fromString('2026-03-01 00:30:00')->getTimestamp();
        $newTime = LocalTime::fromString('2026-03-20 10:00:00')->getTimestamp();
        $activity = new Training()
            ->setAccount($account)
            ->setSport(new Sport()->setInternalSportId(InternalSport::Running->value))
            ->setTime($newTime)
            ->setS(3600)
            ->setUseVO2max(true)
            ->setVO2max(50.0);
        $changeSet = [
            'time' => [$oldTime, $newTime],
        ];

        $recalculationManager = $this->createMock(RecalculationManager::class);
        $recalculationManager->expects($this->exactly($expectedRecalculations))
            ->method('scheduleEffectiveVO2maxShapeCalculation')
            ->with($account);

        $this->listener($recalculationManager)->preUpdate(
            $activity,
            new PreUpdateEventArgs($activity, $this->createStub(EntityManagerInterface::class), $changeSet)
        );
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function timezones(): iterable
    {
        yield '30 days ago in Berlin' => ['Europe/Berlin', 0];
        yield '31 days ago in Auckland' => ['Pacific/Auckland', 1];
    }

    #[DataProvider('timezones')]
    public function testNewActivityUpdatesTheVO2maxShapeOnlyWithinThePeriodOfTheAccount(string $timezone, int $recalculationsAfterLeavingThePeriod): void
    {
        $activity = new Training()
            ->setAccount(new Account(1_700_000_000)->setTimezone(TimezoneIds::idOf($timezone)))
            ->setSport(new Sport()->setInternalSportId(InternalSport::Running->value))
            ->setTime(LocalTime::fromString('2026-03-01 00:30:00')->getTimestamp())
            ->setS(3600)
            ->setUseVO2max(true)
            ->setVO2max(50.0);

        $recalculationManager = $this->createMock(RecalculationManager::class);
        $recalculationManager->expects($this->exactly(1 - $recalculationsAfterLeavingThePeriod))
            ->method('scheduleEffectiveVO2maxShapeCalculation');

        $this->listener($recalculationManager)->postPersist($activity);
    }

    public function testNewActivityWithHeartRateButWithoutEnergyGetsAnEstimate(): void
    {
        $userRepository = $this->createStub(UserRepository::class);
        $userRepository->method('findWeightAt')
            ->willReturn(75.0);
        $activity = $this->newActivity();

        $this->listener($this->createStub(RecalculationManager::class), $userRepository)
            ->prePersist($activity);

        $this->assertSame(882, $activity->getKcal());
    }

    public function testKnownEnergyIsKeptWithoutLookingUpTheWeight(): void
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->expects($this->never())
            ->method('findWeightAt');
        $activity = $this->newActivity()
            ->setKcal(500);

        $this->listener($this->createStub(RecalculationManager::class), $userRepository)
            ->prePersist($activity);

        $this->assertSame(500, $activity->getKcal());
    }

    public function testNightIsCalculatedWithTheOffsetFoundForTheCoordinates(): void
    {
        $timezoneLookup = $this->createStub(TimezoneLookup::class);
        $timezoneLookup->method('isPossible')->willReturn(true);
        $timezoneLookup->method('getTimezonesForCoordinate')->willReturn(['America/New_York']);
        $activity = $this->newActivityInNewYork('2026-06-15 23:00');

        $this->listener($this->createStub(RecalculationManager::class), timezoneLookup: $timezoneLookup)
            ->prePersist($activity);

        $this->assertSame(-240, $activity->getTimezoneOffset());
        $this->assertTrue($activity->isNight());
    }

    public function testNightIsRecalculatedIfOnlyTheOffsetChanges(): void
    {
        $activity = $this->newActivityInNewYork('2026-06-15 23:00')
            ->setTimezoneOffset(-240)
            ->setNight(false);
        $changeSet = [
            'timezoneOffset' => [120, -240],
        ];

        $this->listener($this->createStub(RecalculationManager::class))->preUpdate(
            $activity,
            new PreUpdateEventArgs($activity, $this->createStub(EntityManagerInterface::class), $changeSet)
        );

        $this->assertTrue($activity->isNight());
    }

    private function newActivityInNewYork(string $localTime): Training
    {
        $activity = $this->newActivity();
        $activity->getAccount()
            ->setTimezone(TimezoneIds::idOf('Europe/Berlin'));

        return $activity
            ->setTime(LocalTime::fromString($localTime)->getTimestamp())
            ->setRoute(new Route()->setGeohashes(['dr5regw3pp', 'dr5regw3pq'])->setStartpoint('dr5regw3pp'));
    }

    private function newActivity(): Training
    {
        $account = new Account(1_700_000_000)
            ->setGender(Gender::Male)
            ->setBirthyear(1990);

        return new Training()
            ->setAccount($account)
            ->setSport(new Sport()->setKcal(720))
            ->setTime(1748779200)
            ->setS(3600)
            ->setPulseAvg(150);
    }

    private function listener(RecalculationManager $recalculationManager, ?UserRepository $userRepository = null, ?TimezoneLookup $timezoneLookup = null): ActivityListener
    {
        $configurationManager = $this->createStub(ConfigurationManager::class);
        $configurationManager->method('getList')->willReturn(new RunalyzeConfigurationList(new FakeTranslator(), [
            'vo2max.VO2MAX_DAYS' => '30',
        ]));

        return new ActivityListener(
            $recalculationManager,
            $configurationManager,
            $this->createStub(SportRepository::class),
            $this->createStub(EquipmentRepository::class),
            $timezoneLookup ?? $this->createStub(TimezoneLookup::class),
            new MockClock('2026-03-31 12:00:00 UTC'),
            new HeartRateEnergyModelFactory($userRepository ?? $this->createStub(UserRepository::class))
        );
    }
}
