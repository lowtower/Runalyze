<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Translation;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
final class SummaryStatisticsTranslationTest extends KernelTestCase
{
    #[DataProvider('streakTranslations')]
    public function testStreakMessageUsesLocalizedPluralForm(string $locale, int $count, string $expected): void
    {
        $translator = self::getContainer()->get('translator');
        $message = '%count% day of running since %date%|%count% days of running since %date%';

        $this->assertInstanceOf(TranslatorInterface::class, $translator);
        $this->assertInstanceOf(TranslatorBagInterface::class, $translator);
        $this->assertTrue($translator->getCatalogue($locale)->defines($message, 'messages'));
        $this->assertSame($expected, $translator->trans($message, [
            '%count%' => $count,
            '%date%' => '01.12.2026',
        ], 'messages', $locale));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function streakTranslations(): iterable
    {
        yield 'German singular' => ['de', 1, '1 Tag in Folge gelaufen (seit 01.12.2026)'];
        yield 'German plural' => ['de', 2, '2 Tage in Folge gelaufen (seit 01.12.2026)'];
        yield 'English singular' => ['en', 1, '1 day of running since 01.12.2026'];
        yield 'English plural' => ['en', 2, '2 days of running since 01.12.2026'];
        yield 'Polish singular' => ['pl', 1, '1 dzień biegania z rzędu od 01.12.2026'];
        yield 'Polish few' => ['pl', 2, '2 dni biegania z rzędu od 01.12.2026'];
        yield 'Polish many' => ['pl', 5, '5 dni biegania z rzędu od 01.12.2026'];
        yield 'Catalan singular' => ['ca', 1, '1 dia corrent seguit des del 01.12.2026'];
        yield 'Catalan plural' => ['ca', 2, '2 dies corrent seguits des del 01.12.2026'];
        yield 'Dutch singular' => ['nl', 1, '1 dag achter elkaar hardgelopen sinds 01.12.2026'];
        yield 'Dutch plural' => ['nl', 2, '2 dagen achter elkaar hardgelopen sinds 01.12.2026'];
        yield 'Italian singular' => ['it', 1, '1 giorno di corsa consecutivo dal 01.12.2026'];
        yield 'Italian plural' => ['it', 2, '2 giorni di corsa consecutivi dal 01.12.2026'];
        yield 'Spanish singular' => ['es', 1, '1 día consecutivo corriendo desde el 01.12.2026'];
        yield 'Spanish plural' => ['es', 2, '2 días consecutivos corriendo desde el 01.12.2026'];
        yield 'French singular' => ['fr', 1, '1 jour de course consécutif depuis le 01.12.2026'];
        yield 'French plural' => ['fr', 2, '2 jours de course consécutifs depuis le 01.12.2026'];
    }
}
