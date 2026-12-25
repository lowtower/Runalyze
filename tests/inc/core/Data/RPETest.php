<?php

declare(strict_types=1);

namespace Runalyze\Tests\Data;

use Runalyze\Data\RPE;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class RPETest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return \Iterator<int, array{0: int, 1: bool}>
     */
    public static function valueProvider(): \Iterator
    {
        yield [0, false];
        yield [1, true];
        yield [5, true];
        yield [10, true];
        yield [11, false];
    }

    public function testCompleteList(): void
    {
        $list = RPE::completeList(new FakeTranslator());

        $this->assertCount(10, $list);
        $this->assertSame('2 - Light', $list[2]);
        $this->assertSame('7 - Very Hard', $list[7]);
    }
}
