<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Component\Date\LocalTime;
use App\Twig\DateExtension;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\LocaleSwitcher;

final class DateExtensionTest extends TestCase
{
    #[TestWith(['en', 'Dec 20, 2026'])]
    #[TestWith(['de', '20. Dez. 2026'])]
    #[TestWith(['fr', '20 déc. 2026'])]
    public function testTheLanguageDecidesOnTheOrder(string $locale, string $expected): void
    {
        $this->assertSame($expected, new DateExtension(new LocaleSwitcher($locale, []))->localDate(LocalTime::fromString('2026-12-20 23:59:59'), 'yMMMd'));
    }

    public function testTheTimezoneOfTheDateIsKept(): void
    {
        $this->assertSame('Dec 21', new DateExtension(new LocaleSwitcher('en', []))->localDate(new DateTimeImmutable('2026-12-21 00:30 Pacific/Auckland'), 'MMMd'));
    }
}
