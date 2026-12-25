<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\RpeBadge;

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
        yield [1, '#225ea8'];
        yield [2, '#41b6c4'];
        yield [3, '#41b6c4'];
        yield [4, '#a1dab4'];
        yield [5, '#a1dab4'];
        yield [6, '#fecc5c'];
        yield [7, '#fecc5c'];
        yield [8, '#fd8d3c'];
        yield [9, '#fd8d3c'];
        yield [10, '#e31a1c'];
    }

    #[DataProvider('provideColors')]
    public function testBorderColorDependsOnTheValue(int $rpe, string $color): void
    {
        $this->assertSame('<span class="rpe-icon" style="border-color:' . $color . ';">' . $rpe . '</span>', RpeBadge::render($rpe));
    }
}
