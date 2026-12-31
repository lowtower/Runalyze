<?php

declare(strict_types=1);

namespace App\Tests\Model\Equipment;

use App\Component\Unit\PaceUnit;
use App\Entity\Equipment;
use App\Model\Equipment\EquipmentSorting;
use App\Model\Equipment\EquipmentStatistic;
use App\Model\Equipment\EquipmentStatistics;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class EquipmentStatisticsTest extends TestCase
{
    /**
     * @var \SplObjectStorage<Equipment, string>
     */
    private \SplObjectStorage $labels;

    protected function setUp(): void
    {
        $this->labels = new \SplObjectStorage();
    }

    /**
     * @return array{0: Stub&Equipment, num: ?int, max_pace: ?float, max_distance: ?float}
     */
    private function createEquipmentRow(string $label, bool $isActive, ?int $num = 1, ?float $maxPace = 300.0, ?float $maxDistance = 10.0): array
    {
        $equipment = $this->createStub(Equipment::class);
        $equipment->method('isActive')
            ->willReturn($isActive);
        $this->labels[$equipment] = $label;

        return [
            0 => $equipment,
            'num' => $num,
            'max_pace' => $maxPace,
            'max_distance' => $maxDistance,
        ];
    }

    private function labelFor(Equipment $equipment): string
    {
        return $this->labels[$equipment];
    }

    public function testEmptyQueryResultProducesEmptyStatistics(): void
    {
        $statistics = new EquipmentStatistics([]);

        $this->assertSame([], $statistics->getStatistics());
        $this->assertSame(0, $statistics->getCount());
    }

    public function testSingleActiveEquipmentIsIncluded(): void
    {
        $row = $this->createEquipmentRow('shoe-active', true, 5, 280.0, 42.5);

        $statistics = new EquipmentStatistics([$row]);
        $result = $statistics->getStatistics();

        $this->assertCount(1, $result);
        $this->assertSame($row[0], $result[0]->getEquipment());
        $this->assertSame(5, $result[0]->getNumberOfActivities());
        $this->assertEqualsWithDelta(280.0, $result[0]->getMaximalPace(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(42.5, $result[0]->getMaximalDistance(), PHP_FLOAT_EPSILON);
    }

    public function testSingleInactiveEquipmentIsIncluded(): void
    {
        $row = $this->createEquipmentRow('shoe-inactive', false);

        $statistics = new EquipmentStatistics([$row]);
        $result = $statistics->getStatistics();

        $this->assertCount(1, $result);
        $this->assertSame($row[0], $result[0]->getEquipment());
    }

    public function testGetCountMatchesNumberOfRows(): void
    {
        $rows = [
            $this->createEquipmentRow('a', true),
            $this->createEquipmentRow('b', false),
            $this->createEquipmentRow('c', true),
        ];

        $statistics = new EquipmentStatistics($rows);

        $this->assertSame(3, $statistics->getCount());
    }

    public function testActiveEquipmentIsOrderedBeforeInactiveEquipment(): void
    {
        $rows = [
            $this->createEquipmentRow('inactive-1', false),
            $this->createEquipmentRow('active-1', true),
            $this->createEquipmentRow('inactive-2', false),
            $this->createEquipmentRow('active-2', true),
        ];

        $statistics = new EquipmentStatistics($rows);
        $result = $statistics->getStatistics();

        $labels = array_map(fn (EquipmentStatistic $stat): string => $this->labelFor($stat->getEquipment()), $result);

        $this->assertSame(
            ['active-1', 'active-2', 'inactive-1', 'inactive-2'],
            $labels
        );
    }

    public function testAllActiveEquipmentPreservesOriginalOrder(): void
    {
        $rows = [
            $this->createEquipmentRow('first', true),
            $this->createEquipmentRow('second', true),
            $this->createEquipmentRow('third', true),
        ];

        $statistics = new EquipmentStatistics($rows);
        $result = $statistics->getStatistics();

        $labels = array_map(fn (EquipmentStatistic $stat): string => $this->labelFor($stat->getEquipment()), $result);

        $this->assertSame(['first', 'second', 'third'], $labels);
    }

    public function testAllInactiveEquipmentPreservesOriginalOrder(): void
    {
        $rows = [
            $this->createEquipmentRow('first', false),
            $this->createEquipmentRow('second', false),
        ];

        $statistics = new EquipmentStatistics($rows);
        $result = $statistics->getStatistics();

        $labels = array_map(fn (EquipmentStatistic $stat): string => $this->labelFor($stat->getEquipment()), $result);

        $this->assertSame(['first', 'second'], $labels);
    }

    public function testNullableValuesArePropagatedCorrectly(): void
    {
        $row = $this->createEquipmentRow('no-data', true, null, null, null);

        $statistics = new EquipmentStatistics([$row]);
        $result = $statistics->getStatistics();

        $this->assertNull($result[0]->getNumberOfActivities());
        $this->assertNull($result[0]->getMaximalPace());
        $this->assertNull($result[0]->getMaximalDistance());
    }

    /**
     * @return iterable<string, array{EquipmentSorting, string}>
     */
    public static function sortFields(): iterable
    {
        yield 'name' => [EquipmentSorting::Name, 'Alpha 2'];
        yield 'activities' => [EquipmentSorting::Activities, 'Alpha 2'];
        yield 'date' => [EquipmentSorting::Since, 'Alpha 2'];
        yield 'average distance' => [EquipmentSorting::AverageDistance, 'Alpha 2'];
        yield 'average pace' => [EquipmentSorting::AveragePace, 'Zebra 10'];
        yield 'maximal distance' => [EquipmentSorting::MaximalDistance, 'Alpha 2'];
        yield 'maximal pace' => [EquipmentSorting::MaximalPace, 'Zebra 10'];
        yield 'time' => [EquipmentSorting::Time, 'Alpha 2'];
        yield 'total distance' => [EquipmentSorting::Distance, 'Alpha 2'];
        yield 'notes' => [EquipmentSorting::Notes, 'Alpha 2'];
    }

    #[DataProvider('sortFields')]
    public function testSortsEveryColumnInBothDirections(EquipmentSorting $sort, string $firstAscending): void
    {
        $rows = $this->sortingRows();
        $statistics = new EquipmentStatistics($rows);
        $expected = $firstAscending === 'Alpha 2' ? ['Alpha 2', 'Zebra 10'] : ['Zebra 10', 'Alpha 2'];
        $ascending = $sort->sort($statistics->getStatistics(), true, PaceUnit::SecondsPerKilometer);
        $descending = $sort->sort($statistics->getStatistics(), false, PaceUnit::SecondsPerKilometer);

        $this->assertSame($expected, array_map(static fn (EquipmentStatistic $row): string => $row->getEquipment()->getName(), $ascending));
        $this->assertSame(array_reverse($expected), array_map(static fn (EquipmentStatistic $row): string => $row->getEquipment()->getName(), $descending));
        $this->assertSame(['Zebra 10', 'Alpha 2'], array_map(static fn (EquipmentStatistic $row): string => $row->getEquipment()->getName(), $statistics->getStatistics()));
    }

    public function testSortsPaceByTheDisplayedSpeedUnit(): void
    {
        $rows = new EquipmentStatistics($this->sortingRows())->getStatistics();
        foreach ([EquipmentSorting::AveragePace, EquipmentSorting::MaximalPace] as $sort) {
            $ascending = $sort->sort($rows, true, PaceUnit::KilometerPerHour);
            $descending = $sort->sort($rows, false, PaceUnit::MilesPerHour);
            $this->assertSame('Alpha 2', $ascending[0]->getEquipment()->getName());
            $this->assertSame('Zebra 10', $descending[0]->getEquipment()->getName());
        }
    }

    public function testMissingValuesStayLastInBothDirections(): void
    {
        $source = $this->sortingRows();
        $missing = new Equipment()->setName('Missing');
        $source[] = [
            0 => $missing,
            'num' => null,
            'max_pace' => null,
            'max_distance' => null,
        ];
        $rows = new EquipmentStatistics($source)->getStatistics();
        foreach ([EquipmentSorting::Activities, EquipmentSorting::Since, EquipmentSorting::AverageDistance, EquipmentSorting::AveragePace, EquipmentSorting::MaximalDistance, EquipmentSorting::MaximalPace, EquipmentSorting::Time, EquipmentSorting::Distance] as $sort) {
            foreach ([true, false] as $ascending) {
                $sorted = $sort->sort($rows, $ascending, PaceUnit::SecondsPerKilometer);
                $this->assertSame($missing, $sorted[2]->getEquipment());
            }
        }
    }

    public function testDefaultOrderAndEqualValuesPreserveTheOriginalOrder(): void
    {
        $source = $this->sortingRows();
        $source[1][0]->setNotes($source[0][0]->getNotes());
        $rows = new EquipmentStatistics($source)->getStatistics();

        foreach ([true, false] as $ascending) {
            $this->assertSame($rows, EquipmentSorting::DefaultOrder->sort($rows, $ascending, PaceUnit::SecondsPerKilometer));
            $this->assertSame($rows, EquipmentSorting::Notes->sort($rows, $ascending, PaceUnit::SecondsPerKilometer));
        }
    }

    /**
     * @return list<array{0: Equipment, num: int, max_pace: float, max_distance: float}>
     */
    private function sortingRows(): array
    {
        $first = new Equipment()->setName('Zebra 10')->setNotes('note 10')->setDateStart(new DateTimeImmutable('2025-01-01'))->setDistance(120.0)->setAdditionalKm(20);
        $first->setTime(24000);
        $second = new Equipment()->setName('Alpha 2')->setNotes('note 2')->setDateStart(new DateTimeImmutable('2024-01-01'))->setDistance(20.0)->setAdditionalKm(30);
        $second->setTime(6000);

        return [
            [
                0 => $first,
                'num' => 2,
                'max_pace' => 180.0,
                'max_distance' => 70.0,
            ],
            [
                0 => $second,
                'num' => 1,
                'max_pace' => 240.0,
                'max_distance' => 20.0,
            ],
        ];
    }
}
