<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Sport;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Sport\CalendarView;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class CalendarViewTest extends TestCase
{
    #[DataProvider('views')]
    public function testName(int $storedValue, string $expected): void
    {
        $this->assertSame($expected, CalendarView::from($storedValue)->trans(new FakeTranslator()));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function views(): iterable
    {
        yield 'complete row' => [0, 'complete row'];
        yield 'only icon' => [1, 'only icon'];
        yield 'default of the sport' => [2, 'Inherit from sport'];
    }
}
