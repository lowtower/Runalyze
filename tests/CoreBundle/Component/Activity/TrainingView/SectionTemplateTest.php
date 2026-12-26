<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\TrainingView;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section\RowMessage;
use Runalyze\Bundle\CoreBundle\Tests\Component\Activity\RendersTemplatesTrait;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Markup;

#[Group('default')]
final class SectionTemplateTest extends TestCase
{
    use RendersTemplatesTrait;

    /**
     * @param list<string> $urls
     * @param list<string> $titles
     */
    #[TestWith([true, ['#tabs-plot', '#tabs-zones', '#tabs'], ['<b>Plot</b>', 'Zones', 'All']])]
    #[TestWith([false, ['#tabs-plot', '#tabs-zones'], ['<b>Plot</b>', 'Zones']])]
    public function testMenuSelectsOneOrAllTabs(bool $showAll, array $urls, array $titles): void
    {
        $links = $this->section([
            'change_menu' => [
                'target' => 'tabs',
                'titles' => [
                    'plot' => '<b>Plot</b>',
                    'zones' => 'Zones',
                ],
                'show_all' => $showAll,
            ],
        ])->filter('.change-menu > a.change[target="tabs"]');

        $this->assertSame($urls, $links->extract(['href']));
        $this->assertSame($titles, $links->each(static fn (Crawler $link): string => $link->text()));
    }

    #[TestWith(['glossary/hrv', 'a.window:not([target])'])]
    #[TestWith(['https://example.test/', 'a[target="_blank"]:not(.window)'])]
    public function testHeaderLinksTheHelp(string $url, string $selector): void
    {
        $header = $this->section([
            'help_url' => $url,
        ])->filter('h2');

        $this->assertSame('Header & more', $header->text());
        $this->assertSame([$url], $header->filter($selector)->extract(['href']));
        $this->assertCount(0, $this->section([])->filter('h2 a, .change-menu'));
    }

    public function testMessagesAreEscapedAndCanOpenAWindow(): void
    {
        $messages = new Crawler('<body>' . $this->renderTemplate('activity/training_view/messages.html.twig', [
            'messages' => [
                RowMessage::info('More & <b>more</b>', 'activity/1/splits-info', 'big'),
                RowMessage::info(new Markup('VO<sub>2</sub>max', 'UTF-8'), 'activity/1/vo2max-info'),
                RowMessage::warning('Not corrected'),
            ],
        ]) . '</body>');

        $this->assertSame('More & <b>more</b>', $messages->filter('p.info > a.window[data-size="big"][href="activity/1/splits-info"]')->text());
        $this->assertCount(1, $messages->filter('p.info > a.window:not([data-size])[href="activity/1/vo2max-info"] > sub'));
        $this->assertSame('Not corrected', $messages->filter('p.warning')->html());
    }

    public function testNotesAreEscapedAndKeepLineBreaks(): void
    {
        $notes = new Crawler('<body>' . $this->renderTemplate('activity/training_view/notes.html.twig', [
            'race_result' => null,
            'notes_label' => 'Notes:',
            'notes' => "<script>alert('x')</script>\nSecond line",
            'weather_source' => null,
            'created' => null,
            'modified' => null,
        ]) . '</body>');

        $this->assertCount(0, $notes->filter('script'));
        $this->assertStringContainsString("<script>alert('x')</script>", $notes->text());
        $this->assertCount(2, $notes->filter('p.file > br'));
    }

    public function testFitDetailsLinkTheGlossary(): void
    {
        $details = new Crawler($this->renderTemplate('activity/training_view/fitdetails.html.twig', [
            'header' => 'FIT data',
            'rows' => [
                [
                    'desc' => 'VO2MAX avg:',
                    'glossary' => 'vo2max',
                    'value' => '50',
                ],
                [
                    'desc' => 'Creator:',
                    'value' => '<b>watch</b>',
                ],
            ],
        ]));

        $this->assertSame(['glossary/vo2max'], $details->filter('td > a.window.left')->extract(['href']));
        $this->assertCount(0, $details->filter('b'));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function section(array $data): Crawler
    {
        return new Crawler('<body>' . $this->renderTemplate('activity/training_view/section.html.twig', $data + [
            'is_first' => true,
            'header' => 'Header & more',
            'help_url' => '',
            'change_menu' => null,
            'container_id' => '',
            'rows' => [],
        ]) . '</body>');
    }
}
