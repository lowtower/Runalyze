<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Math;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Math\NumericStringConverter;

#[Group('default')]
final class NumericStringConverterTest extends TestCase
{
    #[DataProvider('provideValues')]
    public function testConvertsASingleValue(string $value, float|int|null $expected): void
    {
        $this->assertSame($expected, NumericStringConverter::toNumber($value));
    }

    /**
     * @return iterable<string, array{string, float|int|null}>
     */
    public static function provideValues(): iterable
    {
        yield 'integer' => ['142', 142];
        yield 'negative decimal' => ['-12.5', -12.5];
        yield 'surrounding whitespace' => [' 7 ', 7];
        yield 'zero' => ['0', 0];
        yield 'empty string' => ['', null];
        yield 'text' => ['invalid', null];
    }

    public function testConvertsAListAndKeepsMissingValues(): void
    {
        $this->assertSame([120, null, 121.5], NumericStringConverter::toNumbers(['120', '', '121.5']));
    }
}
