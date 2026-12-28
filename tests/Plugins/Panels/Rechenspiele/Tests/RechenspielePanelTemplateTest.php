<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Rechenspiele\Tests;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

#[Group('plugin')]
#[Group('requiresKernel')]
final class RechenspielePanelTemplateTest extends KernelTestCase
{
    public function testEscapedNonBreakingSpaceInTranslatedLabelRendersAsWhitespace(): void
    {
        $output = self::getContainer()->get(Environment::class)->render('@Rechenspiele/panel.html.twig', [
            'plugin_id' => 5,
            'panel_data' => [
                'rows' => [
                    [
                        'label' => 'Entspannter&nbsp;TRIMP',
                        'abbreviation' => '',
                        'value' => '4',
                        'percent' => 4,
                        'tone' => 'blue',
                        'glossary' => null,
                    ],
                    [
                        'label' => 'Stress Balance',
                        'abbreviation' => 'TSB',
                        'value' => '-14',
                        'percent' => 14,
                        'tone' => 'red',
                        'glossary' => 'tsb',
                    ],
                ],
                'missing_vo2max' => false,
                'insufficient_activities' => false,
            ],
        ]);

        $this->assertStringNotContainsString('nbsp;', (string) $output);
        $table = new Crawler($output)->filter('#rechenspiele-values');
        $this->assertSame(['Entspannter TRIMP', 'Stress Balance (TSB)'], $table->filter('th')->each(static fn (Crawler $cell): string => $cell->text()));
        $this->assertSame('glossary/tsb', $table->selectLink('Stress Balance (TSB)')->attr('href'));
        $this->assertSame('14', $table->filter('progress.d-progress-error')->attr('value'));
    }
}
