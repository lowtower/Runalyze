<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\EntityListener;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Account\Gender;
use Runalyze\Bundle\CoreBundle\Component\Account\TimezoneIds;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\EntityListener\ActivityListener;
use Runalyze\Bundle\CoreBundle\Repository\EquipmentRepository;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\HeartRateEnergyModelFactory;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Import\TimezoneLookup;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;
use Runalyze\Tests\Fake\FakeTranslator;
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

    private function listener(RecalculationManager $recalculationManager, ?UserRepository $userRepository = null): ActivityListener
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
            $this->createStub(TimezoneLookup::class),
            new MockClock('2026-03-31 12:00:00 UTC'),
            new HeartRateEnergyModelFactory($userRepository ?? $this->createStub(UserRepository::class))
        );
    }
}
