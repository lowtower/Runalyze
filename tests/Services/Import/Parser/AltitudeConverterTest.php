<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Parser;

use App\Services\Import\Parser\AltitudeConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('import')]
final class AltitudeConverterTest extends TestCase
{
    #[DataProvider('provideAltitudes')]
    public function testConvertsAltitudeToMeters(string $value, float|int|null $expected): void
    {
        $this->assertSame($expected, AltitudeConverter::toMeters($value));
    }

    /**
     * @return iterable<string, array{string, float|int|null}>
     */
    public static function provideAltitudes(): iterable
    {
        yield 'whole meters' => ['123', 123];
        yield 'one decimal' => ['123.8', 123.8];
        yield 'many decimals' => ['123.4000015258789', 123.4];
        yield 'below sea level' => ['-2.6', -2.6];
        yield 'sea level' => ['0', 0];
        yield 'missing' => ['', null];
        yield 'text' => ['invalid', null];
    }
}
