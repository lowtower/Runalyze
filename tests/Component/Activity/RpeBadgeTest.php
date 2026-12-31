<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity;

use App\Component\Activity\RpeBadge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class RpeBadgeTest extends TestCase
{
    #[TestWith([null])]
    #[TestWith([0])]
    #[TestWith([11])]
    public function testNothingIsShownWithoutValidValue(?int $rpe): void
    {
        $this->assertSame('', RpeBadge::render($rpe));
    }

    /**
     * @return iterable<array{int, string}>
     */
    public static function provideColors(): iterable
    {
        yield [1, 'var(--color-zone-1)'];
        yield [2, 'var(--color-zone-1)'];
        yield [3, 'var(--color-zone-2)'];
        yield [4, 'var(--color-zone-2)'];
        yield [5, 'var(--color-zone-3)'];
        yield [6, 'var(--color-zone-3)'];
        yield [7, 'var(--color-zone-4)'];
        yield [8, 'var(--color-zone-4)'];
        yield [9, 'var(--color-zone-5)'];
        yield [10, 'var(--color-zone-5)'];
    }

    #[DataProvider('provideColors')]
    public function testBorderColorDependsOnTheValue(int $rpe, string $color): void
    {
        $this->assertSame('<span class="rpe-icon" style="border-color:' . $color . ';">' . $rpe . '</span>', RpeBadge::render($rpe));
    }
}
