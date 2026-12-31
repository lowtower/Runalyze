<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Plugins\Statistics\Eddington\EddingtonNumber;

#[Group('plugin')]
final class EddingtonNumberTest extends TestCase
{
    /**
     * @param list<float> $values
     */
    #[DataProvider('provideDailyValues')]
    public function testCountsDaysThatReachTheNumber(array $values, int $value, int $missingDaysForNext): void
    {
        $number = new EddingtonNumber($values);

        $this->assertSame($value, $number->value);
        $this->assertSame($missingDaysForNext, $number->missingDaysForNext);
    }

    /**
     * @return iterable<string, array{list<float>, int, int}>
     */
    public static function provideDailyValues(): iterable
    {
        yield 'no days' => [[], 0, 1];
        yield 'only days below one' => [[0.99, 0.5], 0, 1];
        yield 'one long day' => [[100.0], 1, 1];
        yield 'exact values in any order' => [[1.0, 3.0, 2.0, 3.0, 3.0], 3, 4];
        yield 'value just below the number' => [[3.0, 2.99, 3.0], 2, 1];
        yield 'some days already reach the next number' => [[5.0, 5.0, 4.0, 4.0], 4, 3];
        yield 'more days than the number' => [[2.5, 2.5, 2.5, 2.5], 2, 3];
    }
}
