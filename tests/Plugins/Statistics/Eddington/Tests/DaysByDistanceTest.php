<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Plugins\Statistics\Eddington\DaysByDistance;

#[Group('plugin')]
final class DaysByDistanceTest extends TestCase
{
    /**
     * @param list<float> $distances
     * @param array<int, int> $days
     */
    #[DataProvider('provideDistances')]
    public function testCountsTheDaysThatReachEachDistance(array $distances, array $days): void
    {
        $this->assertSame($days, DaysByDistance::count($distances));
    }

    /**
     * @return iterable<string, array{list<float>, array<int, int>}>
     */
    public static function provideDistances(): iterable
    {
        yield 'no days' => [[], [
            1 => 0,
        ]];
        yield 'only days below one' => [[0.99], [
            1 => 0,
        ]];
        yield 'exact distances in any order' => [[2.0, 3.0, 1.0], [
            1 => 3,
            2 => 2,
            3 => 1,
            4 => 0,
        ]];
        yield 'distances just below the next one' => [[2.99, 1.99], [
            1 => 2,
            2 => 1,
            3 => 0,
        ]];
        yield 'distances without own days' => [[4.0, 1.0], [
            1 => 2,
            2 => 1,
            3 => 1,
            4 => 1,
            5 => 0,
        ]];
    }
}
