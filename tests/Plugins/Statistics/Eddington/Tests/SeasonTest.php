<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Plugins\Statistics\Eddington\Season;

#[Group('plugin')]
final class SeasonTest extends TestCase
{
    #[DataProvider('provideDates')]
    public function testStartsWithTheFirstDayOfTheChosenMonth(string $date, int $firstMonth, int $firstYear, string $label): void
    {
        $season = Season::containing(new DateTimeImmutable($date . ' UTC'), $firstMonth);

        $this->assertSame($firstYear, $season->firstYear);
        $this->assertSame($label, $season->label());
    }

    /**
     * @return iterable<string, array{string, int, int, string}>
     */
    public static function provideDates(): iterable
    {
        yield 'last day of a season' => ['2025-09-30 23:59:59', 10, 2024, '2024/25'];
        yield 'first day of a season' => ['2025-10-01', 10, 2025, '2025/26'];
        yield 'turn of the century' => ['2000-01-01', 10, 1999, '1999/00'];
        yield 'season equal to the calendar year, first day' => ['2025-01-01', 1, 2025, '2025'];
        yield 'season equal to the calendar year, last day' => ['2025-12-31', 1, 2025, '2025'];
        yield 'season from December' => ['2025-11-30', 12, 2024, '2024/25'];
    }
}
