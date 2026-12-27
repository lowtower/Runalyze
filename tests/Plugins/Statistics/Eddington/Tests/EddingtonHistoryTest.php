<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Plugins\Statistics\Eddington\EddingtonHistory;
use Runalyze\Plugins\Statistics\Eddington\EddingtonNumber;

#[Group('plugin')]
final class EddingtonHistoryTest extends TestCase
{
    /**
     * @param array<int, float> $distances
     * @param array<int, int> $history
     */
    #[DataProvider('provideDistances')]
    public function testContainsTheFirstDayAndEachDayThatRaisedTheNumber(array $distances, array $history): void
    {
        $this->assertSame($history, EddingtonHistory::fromDistances($distances));
    }

    /**
     * @return iterable<string, array{array<int, float>, array<int, int>}>
     */
    public static function provideDistances(): iterable
    {
        yield 'no days' => [[], []];
        yield 'first day below one' => [[
            10 => 0.99,
            20 => 1.0,
        ], [
            10 => 0,
            20 => 1,
        ]];
        yield 'long days raise the number one by one' => [[
            10 => 9.0,
            20 => 9.0,
            30 => 9.0,
        ], [
            10 => 1,
            20 => 2,
            30 => 3,
        ]];
        yield 'days that are too short change nothing' => [[
            10 => 3.0,
            20 => 1.99,
            30 => 1.0,
            40 => 2.0,
        ], [
            10 => 1,
            40 => 2,
        ]];
        yield 'earlier short days do not count for later numbers' => [[
            10 => 2.0,
            20 => 2.0,
            30 => 3.0,
            40 => 3.0,
            50 => 3.0,
        ], [
            10 => 1,
            20 => 2,
            50 => 3,
        ]];
    }

    public function testMatchesTheNumberOnEachDay(): void
    {
        $distances = [];
        $current = 0;
        for ($day = 1; $day <= 300; ++$day) {
            $distances[$day] = ($day * 37 % 101) / 4;
            $current = EddingtonHistory::fromDistances($distances)[$day] ?? $current;

            $this->assertSame(new EddingtonNumber($distances)->value, $current);
        }
    }
}
