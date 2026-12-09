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

    #[\PHPUnit\Framework\Attributes\DataProvider('valueProvider')]
    public function testValidRPE(int $value, bool $expected): void
    {
        $this->assertSame($expected, RPE::validRPE($value));
    }

    /**
     * @return \Iterator<int, array{0: int, 1: string}>
     */
    public static function stringProvider(): \Iterator
    {
        yield [1, '1 - Very light'];
        yield [3, '3 - Moderat'];
        yield [5, '5 - Hard'];
        yield [10, '10 - Maximal exertion'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('stringProvider')]
    public function testGetString(int $value, string $expected): void
    {
        $this->assertSame($expected, RPE::getString(new FakeTranslator(), $value));
    }

    public function testGetStringForInvalidValue(): void
    {
        $this->assertNull(RPE::getString(new FakeTranslator(), 99));
    }

    public function testCompleteList(): void
    {
        $list = RPE::completeList(new FakeTranslator());

        $this->assertCount(10, $list);
        $this->assertSame('2 - Light', $list[2]);
        $this->assertSame('7 - Very Hard', $list[7]);
    }
}
