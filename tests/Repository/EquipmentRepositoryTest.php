<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\Account;
use App\Entity\Equipment;
use App\Entity\Notification;
use App\Entity\Training;
use App\EntityListener\EquipmentUpdateSubscriber;
use App\Repository\EquipmentRepository;
use App\Repository\TrainingRepository;
use App\Tests\Fake\FakeTranslator;
use DateTime;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\DataProvider;

#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class EquipmentRepositoryTest extends AbstractRepositoryTestCase
{
    protected EquipmentRepository $EquipmentRepository;

    protected TrainingRepository $TrainingRepository;

    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->EquipmentRepository = $this->getEntityManager()
            ->getRepository(Equipment::class);
        $this->TrainingRepository = $this->getEntityManager()
            ->getRepository(Training::class);
        $this->Account = $this->getDefaultAccount();
    }

    public function testEquipmentUpdateListenerIsRegisteredOnce(): void
    {
        $listeners = $this->getEntityManager()->getEventManager()->getListeners(Events::onFlush);

        $this->assertCount(1, array_filter(
            $listeners,
            static fn (object $listener): bool => $listener instanceof EquipmentUpdateSubscriber
        ));
    }

    public function testEmptyDatabase(): void
    {
        $this->assertEmpty($this->EquipmentRepository->findForTypeId(1, new Account(1_700_000_000)));
    }

    public function testFindForPanelScopesResultsToTheAccount(): void
    {
        $equipmentTypeId = $this->idOf($this->getDefaultAccountsClothesType());

        $this->assertSame([], $this->EquipmentRepository->findForPanel($equipmentTypeId, $this->getEmptyAccount()));
    }

    public function testFindForPanelOrdersActiveEquipmentFirstAndThenByDistance(): void
    {
        $equipment = $this->EquipmentRepository->findForTypeId(
            $this->idOf($this->getDefaultAccountsClothesType()),
            $this->Account
        );

        $this->assertGreaterThanOrEqual(2, count($equipment));

        foreach ($equipment as $index => $item) {
            $item->setDateEnd(new \DateTime('2024-01-01'));
            $item->setDistance((float) (count($equipment) - $index));
        }

        $equipment[0]->setDateEnd();
        $equipment[0]->setDistance(0.5);
        $this->getEntityManager()->flush();

        $expectedIds = array_map(
            static fn (Equipment $item): ?int => $item->getId(),
            [$equipment[0], ...array_slice($equipment, 1)]
        );

        $result = $this->EquipmentRepository->findForPanel(
            $this->idOf($this->getDefaultAccountsClothesType()),
            $this->Account
        );

        $this->assertSame($expectedIds, array_map(
            static fn (Equipment $item): ?int => $item->getId(),
            $result
        ));
    }

    public function testFindForPanelHydratesImmutableEquipmentDates(): void
    {
        $equipmentTypeId = $this->idOf($this->getDefaultAccountsClothesType());
        $equipment = $this->EquipmentRepository->findForTypeId($equipmentTypeId, $this->Account)[0];
        $equipmentId = $equipment->getId();

        $equipment->setDateStart(new DateTimeImmutable('2025-11-19'));
        $equipment->setDateEnd(new DateTimeImmutable('2026-11-19'));
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $metadata = $this->getEntityManager()->getClassMetadata(Equipment::class);
        $this->assertSame(Types::DATE_IMMUTABLE, $metadata->getTypeOfField('dateStart'));
        $this->assertSame(Types::DATE_IMMUTABLE, $metadata->getTypeOfField('dateEnd'));

        $results = $this->EquipmentRepository->findForPanel($equipmentTypeId, $this->Account);
        $reloaded = array_find($results, fn ($candidate): bool => $candidate->getId() === $equipmentId);

        $this->assertInstanceOf(\App\Entity\Equipment::class, $reloaded);
        $this->assertInstanceOf(DateTimeImmutable::class, $reloaded->getDateStart());
        $this->assertInstanceOf(DateTimeImmutable::class, $reloaded->getDateEnd());
        $this->assertSame('2025-11-19', $reloaded->getDateStart()->format('Y-m-d'));
        $this->assertSame('2026-11-19', $reloaded->getDateEnd()->format('Y-m-d'));
    }

    public function testEquipmentDatesRoundTripAsImmutableValues(): void
    {
        $equipment = $this->EquipmentRepository->findForTypeId(
            $this->idOf($this->getDefaultAccountsClothesType()),
            $this->Account
        )[0];

        $equipmentId = $equipment->getId();
        $equipment->setDateStart(new DateTime('2024-03-29'));
        $equipment->setDateEnd(new DateTimeImmutable('2024-10-27'));
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $reloaded = $this->EquipmentRepository->find($equipmentId);

        $this->assertInstanceOf(\App\Entity\Equipment::class, $reloaded);
        $this->assertInstanceOf(DateTimeImmutable::class, $reloaded->getDateStart());
        $this->assertInstanceOf(DateTimeImmutable::class, $reloaded->getDateEnd());
        $this->assertSame('2024-03-29', $reloaded->getDateStart()->format('Y-m-d'));
        $this->assertSame('2024-10-27', $reloaded->getDateEnd()->format('Y-m-d'));
        $this->assertFalse($reloaded->isActive());
    }

    public function testReplacingEquipmentAndEditingTheActivityInOneFlushUsesTheOriginalTotals(): void
    {
        [$removed, $retained, $added] = $this->EquipmentRepository->findForTypeId(
            $this->idOf($this->getDefaultAccountsClothesType()),
            $this->Account
        );
        $activity = $this->getActivityForDefaultAccount(duration: 1800, distance: 5.0)
            ->addEquipment($removed)
            ->addEquipment($retained);
        $this->TrainingRepository->save($activity);

        $activity->removeEquipment($removed);
        $activity->addEquipment($added)->setS(2400)->setDistance(7.5);
        $this->TrainingRepository->save($activity);

        foreach ([$removed, $retained, $added] as $equipment) {
            $this->getEntityManager()->refresh($equipment);
            $this->assertSame($equipment === $removed ? 0 : 2400, $equipment->getTime());
            $this->assertSame($equipment === $removed ? 0.0 : 7.5, $equipment->getDistance());
        }
    }

    /**
     * @return iterable<string, array{?int, ?int, int, float, int, int}>
     */
    public static function equipmentLimits(): iterable
    {
        yield 'distance is reached' => [500, null, 495, 5.0, 1800, 1];
        yield 'distance is not reached' => [500, null, 494, 5.0, 1800, 0];
        yield 'distance was already exceeded' => [500, null, 500, 5.0, 1800, 0];
        yield 'duration is reached' => [null, 1800, 0, 5.0, 1800, 1];
        yield 'duration is not reached' => [null, 1801, 0, 5.0, 1800, 0];
        yield 'no limit' => [null, null, 1000, 5.0, 1800, 0];
    }

    #[DataProvider('equipmentLimits')]
    public function testAnActivityThatReachesTheEquipmentLimitNotifiesTheAccount(
        ?int $maximalDistance,
        ?int $maximalDuration,
        int $previousDistance,
        float $distance,
        int $duration,
        int $expectedNotifications
    ): void {
        $equipment = $this->equipmentWithLimit($maximalDistance, $maximalDuration, $previousDistance);

        $this->TrainingRepository->save(
            $this->getActivityForDefaultAccount(duration: $duration, distance: $distance)->addEquipment($equipment)
        );

        $notifications = $this->notifications();
        $this->assertCount($expectedNotifications, $notifications);

        foreach ($notifications as $notification) {
            $this->assertSame(
                'Your equipment "' . $equipment->getName() . '" has reached its maximal distance or duration.',
                $notification->getMessage()->getText(new FakeTranslator())
            );
        }
    }

    public function testTheEquipmentLimitIsReportedOnlyOnceAndAlsoForEditedActivities(): void
    {
        $equipment = $this->equipmentWithLimit(500, null, 490);
        $activity = $this->getActivityForDefaultAccount(duration: 1800, distance: 5.0)->addEquipment($equipment);
        $this->TrainingRepository->save($activity);
        $this->assertSame([], $this->notifications());

        $activity->setDistance(10.0);
        $this->TrainingRepository->save($activity);
        $this->assertCount(1, $this->notifications());

        $this->TrainingRepository->save(
            $this->getActivityForDefaultAccount(duration: 1800, distance: 5.0)->addEquipment($equipment)
        );
        $this->assertCount(1, $this->notifications());
    }

    public function testRetiredEquipmentIsNotReported(): void
    {
        $equipment = $this->equipmentWithLimit(500, null, 495)->setDateEnd(new DateTimeImmutable('2026-01-01'));

        $this->TrainingRepository->save(
            $this->getActivityForDefaultAccount(duration: 1800, distance: 5.0)->addEquipment($equipment)
        );

        $this->assertSame([], $this->notifications());
    }

    private function equipmentWithLimit(?int $maximalDistance, ?int $maximalDuration, int $previousDistance): Equipment
    {
        $type = $this->getDefaultAccountsClothesType()
            ->setMaxKm($maximalDistance)
            ->setMaxTime($maximalDuration);
        $equipment = $this->EquipmentRepository->findForTypeId($this->idOf($type), $this->Account)[0]
            ->setAdditionalKm($previousDistance);
        $this->getEntityManager()->flush();

        foreach ($this->notifications() as $notification) {
            $this->getEntityManager()->remove($notification);
        }
        $this->getEntityManager()->flush();

        return $equipment;
    }

    /**
     * @return list<Notification>
     */
    private function notifications(): array
    {
        return $this->getEntityManager()->getRepository(Notification::class)->findBy([
            'account' => $this->Account,
        ]);
    }

    public function testEquipmentStatistics(): void
    {
        $clothes = $this->EquipmentRepository->findForTypeId($this->idOf($this->getDefaultAccountsClothesType()), $this->Account);

        $this->assertNotEmpty($clothes);

        $this->TrainingRepository->save(
            $this->getActivityForDefaultAccount(null, 3600, 10.0)
                ->addEquipment($clothes[0])
        );
        $this->TrainingRepository->save(
            $this->getActivityForDefaultAccount(null, 1800, 7.5)
                ->addEquipment($clothes[0])
        );
        $this->TrainingRepository->save(
            $this->getActivityForDefaultAccount(null, 3600, 12.0)
                ->addEquipment($clothes[1])
        );

        $statistics = $this->EquipmentRepository->getStatisticsForType($this->idOf($this->getDefaultAccountsClothesType()), $this->Account);

        $this->assertSame(2, $statistics->getCount());
        $this->assertEquals(2, $statistics->getStatistics()[0]->getNumberOfActivities());
        $this->assertEqualsWithDelta(10.0, $statistics->getStatistics()[0]->getMaximalDistance(), PHP_FLOAT_EPSILON);
        $this->assertEquals(240, $statistics->getStatistics()[0]->getMaximalPace());
        $this->assertEquals(1, $statistics->getStatistics()[1]->getNumberOfActivities());
        $this->assertEqualsWithDelta(12.0, $statistics->getStatistics()[1]->getMaximalDistance(), PHP_FLOAT_EPSILON);
        $this->assertEquals(300, $statistics->getStatistics()[1]->getMaximalPace());
    }
}
