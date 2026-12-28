<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\TrainingView;

use App\Component\Activity\TrainingView\Section\RowMessage;
use App\Tests\Component\Activity\RendersApplicationTemplatesTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Markup;

#[Group('requiresKernel')]
final class SectionTemplateTest extends KernelTestCase
{
    use RendersApplicationTemplatesTrait;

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
        ])->filter('nav > a.change[target="tabs"]');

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

        $this->assertSame('Header & more Help', $header->text());
        $this->assertSame([$url], $header->filter($selector)->extract(['href']));
        $this->assertCount(0, $this->section([])->filter('h2 a, nav'));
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

        $this->assertSame('More & <b>more</b>', $messages->filter('li > a.window[data-size="big"][href="activity/1/splits-info"]')->text());
        $this->assertCount(1, $messages->filter('li > a.window:not([data-size])[href="activity/1/vo2max-info"] > sub'));
        $this->assertSame('Not corrected', $messages->filter('li.text-warning')->text());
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
        $this->assertSame("<script>alert('x')</script>\nSecond line", $notes->filter('p')->text(normalizeWhitespace: false));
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

        $this->assertSame(['glossary/vo2max'], $details->filter('dt > a.window')->extract(['href']));
        $this->assertCount(0, $details->filter('b'));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function section(array $data): Crawler
    {
        return new Crawler('<body>' . $this->renderTemplate('activity/training_view/section.html.twig', $data + [
            'header' => 'Header & more',
            'help_url' => '',
            'change_menu' => null,
            'container_id' => '',
            'rows' => [],
        ]) . '</body>');
    }
}
