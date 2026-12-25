<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Doctrine\Types;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Doctrine\Types\JsonArrayType;

#[Group('default')]
final class JsonArrayTypeTest extends TestCase
{
    /**
     * @param array<array-key, mixed>|null $expected
     */
    #[DataProvider('storedValues')]
    public function testOnlyArraysAreRead(?string $stored, ?array $expected): void
    {
        $this->assertSame($expected, new JsonArrayType()->convertToPHPValue($stored, $this->createStub(AbstractPlatform::class)));
    }

    /**
     * @return iterable<string, array{?string, array<array-key, mixed>|null}>
     */
    public static function storedValues(): iterable
    {
        yield 'object' => ['{"keys":["a"]}', [
            'keys' => ['a'],
        ]];
        yield 'list' => ['[1,2]', [1, 2]];
        yield 'number' => ['-1', null];
        yield 'text' => ['"abc"', null];
        yield 'null' => ['null', null];
        yield 'missing' => [null, null];
    }
}
