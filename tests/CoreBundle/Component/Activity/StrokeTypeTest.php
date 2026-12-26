<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\StrokeType;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class StrokeTypeTest extends TestCase
{
    #[DataProvider('strokeTypes')]
    public function testShortName(int $storedValue, string $expected): void
    {
        $this->assertSame($expected, StrokeType::from($storedValue)->shortName(new FakeTranslator()));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function strokeTypes(): iterable
    {
        yield 'freestyle' => [0, 'Freestyle'];
        yield 'backstroke' => [1, 'Back'];
        yield 'breaststroke' => [2, 'Breast'];
        yield 'butterfly' => [3, 'Butterfly'];
        yield 'drill' => [4, 'Drill'];
        yield 'mixed' => [5, 'Mixed'];
        yield 'rest lane' => [99, 'Break'];
    }
}
