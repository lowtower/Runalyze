<?php

declare(strict_types=1);

namespace App\Tests\Component\Tool\VO2maxAnalysis;

use App\Component\Tool\VO2maxAnalysis\RaceAnalysis;
use App\Component\Tool\VO2maxAnalysis\RaceSorting;
use App\Entity\Training;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RaceSortingTest extends TestCase
{
    /**
     * @param list<string> $ascendingNames
     */
    #[DataProvider('provideSortings')]
    public function testRacesAreSortedInBothDirections(RaceSorting $sorting, array $ascendingNames): void
    {
        $races = [
            $this->race('old', time: 100, distance: 21.1, seconds: 6000.0, vo2maxByTime: 48.0),
            $this->race('new', time: 300, distance: 10.0, seconds: 3000.0, vo2maxByTime: 45.0),
            $this->race('short', time: 200, distance: 5.0, seconds: 1100.0, vo2maxByTime: 51.0),
        ];
        $names = static fn (array $sorted): array => array_map(static fn (RaceAnalysis $race): string => $race->getName(), $sorted);

        $this->assertSame($ascendingNames, $names($sorting->sort($races, true)));
        $this->assertSame(array_reverse($ascendingNames), $names($sorting->sort($races, false)));
    }

    /**
     * @return iterable<string, array{RaceSorting, list<string>}>
     */
    public static function provideSortings(): iterable
    {
        yield 'date' => [RaceSorting::Date, ['old', 'short', 'new']];
        yield 'distance' => [RaceSorting::Distance, ['short', 'new', 'old']];
        yield 'duration' => [RaceSorting::Duration, ['short', 'new', 'old']];
        yield 'deviation' => [RaceSorting::Deviation, ['new', 'old', 'short']];
        yield 'corrector' => [RaceSorting::Corrector, ['new', 'old', 'short']];
    }

    public function testEverySortingHasALabel(): void
    {
        $this->assertSame(
            ['Date', 'Distance', 'Time', 'Deviation', 'Corrector'],
            array_map(static fn (RaceSorting $sorting): string => $sorting->trans(new FakeTranslator()), RaceSorting::cases())
        );
    }

    private function race(string $name, int $time, float $distance, float $seconds, float $vo2maxByTime): RaceAnalysis
    {
        $activity = new Training()
            ->setTitle($name)
            ->setTime($time)
            ->setDistance($distance)
            ->setS($seconds)
            ->setVO2max(50.0)
            ->setVO2maxByTime($vo2maxByTime);

        return new RaceAnalysis($activity, 1.0, 50.0, new FakeTranslator());
    }
}
