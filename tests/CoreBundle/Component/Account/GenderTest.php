<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Account;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Account\Gender;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class GenderTest extends TestCase
{
    #[DataProvider('genders')]
    public function testName(int $storedValue, string $expected): void
    {
        $this->assertSame($expected, Gender::from($storedValue)->trans(new FakeTranslator()));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function genders(): iterable
    {
        yield 'unknown' => [0, 'not set'];
        yield 'male' => [1, 'male'];
        yield 'female' => [2, 'female'];
    }
}
