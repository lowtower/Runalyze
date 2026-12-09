<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Translation;

use Runalyze\Plugins\Statistics\MonthlyStats\MonthlyStatisticsMetricSelection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
final class MonthlyStatsTranslationTest extends KernelTestCase
{
    public function testMonthlyStatsAnalysisLabelsAreTranslatedIntoGerman(): void
    {
        $translator = self::getContainer()->get('translator');

        $this->assertInstanceOf(TranslatorInterface::class, $translator);
        $this->assertSame('nach Höhenmetern', $translator->trans('by elevation', [], 'messages', 'de'));
        $this->assertSame('nach Energie', $translator->trans('by energy', [], 'messages', 'de'));
        $this->assertSame('nach TRIMP', $translator->trans('by trimp', [], 'messages', 'de'));
        $this->assertSame('nach Anzahl', $translator->trans('by number', [], 'messages', 'de'));
    }

    public function testMetricSelectionContainsLocalizedLabels(): void
    {
        $translator = self::getContainer()->get('translator');

        $this->assertInstanceOf(TranslatorInterface::class, $translator);
        $this->assertInstanceOf(LocaleAwareInterface::class, $translator);

        $previousLocale = $translator->getLocale();
        $translator->setLocale('de');

        try {
            $selection = new MonthlyStatisticsMetricSelection($translator, MonthlyStatisticsMetricSelection::TRIMP);

            $this->assertSame([
                MonthlyStatisticsMetricSelection::DISTANCE => 'nach Distanz',
                MonthlyStatisticsMetricSelection::TIME => 'nach Zeit',
                MonthlyStatisticsMetricSelection::ELEVATION => 'nach Höhenmetern',
                MonthlyStatisticsMetricSelection::ENERGY => 'nach Energie',
                MonthlyStatisticsMetricSelection::TRIMP => 'nach TRIMP',
                MonthlyStatisticsMetricSelection::NUMBER => 'nach Anzahl',
            ], $selection->getList());
            $this->assertSame('nach TRIMP', $selection->getCurrentLabel());

            $selection->setCurrentKey('unknown');
            $this->assertSame('nach Distanz', $selection->getCurrentLabel());
        } finally {
            $translator->setLocale($previousLocale);
        }
    }
}
