<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\TrainingView;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Tests\Component\Activity\RendersTemplatesTrait;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Markup;

#[Group('default')]
final class ToolbarTemplateTest extends TestCase
{
    use RendersTemplatesTrait;

    #[TestWith(['splits', 'splits-info', 'big'])]
    #[TestWith(['vo2max', 'vo2max-info', 'small'])]
    #[TestWith(['elevation', 'elevation-info', 'normal'])]
    #[TestWith(['climb_score', 'climb-score', 'normal'])]
    #[TestWith(['time_series', 'time-series-info', 'big'])]
    #[TestWith(['sub_segments', 'sub-segments-info', 'big'])]
    public function testOnlyAvailableToolsAreLinked(string $tool, string $path, string $size): void
    {
        $links = $this->render([
            'tools' => [$tool],
        ])->filterXPath('//li[span/i[contains(@class, "fa-magic")]]//a');

        $this->assertSame([['activity/42/' . $path, $size]], $links->extract(['href', 'data-size']));
    }

    public function testToolsAndShareMenuAreHiddenWithoutEntries(): void
    {
        $page = $this->render();

        $this->assertCount(0, $page->filter('.fa-magic'));
        $this->assertCount(0, $page->filter('.fa-share-alt'));
    }

    #[TestWith([true, 'Edit race result'])]
    #[TestWith([false, 'Add race result'])]
    public function testRaceResultLinkDependsOnAnExistingResult(bool $hasRaceResult, string $label): void
    {
        $page = $this->render([
            'has_race_result' => $hasRaceResult,
        ]);

        $this->assertSame($label, $page->filter('a[href="my/raceresult/42"]')->text());
    }

    #[TestWith([true, 'Make private', 'fa-lock'])]
    #[TestWith([false, 'Make public', 'fa-unlock'])]
    public function testPrivacyButtonOffersTheOppositeState(bool $isPublic, string $label, string $icon): void
    {
        $button = $this->render([
            'is_public' => $isPublic,
        ])->filter('button[data-runalyze-activity-action="privacy"][data-activityid="42"]');

        $this->assertSame($label, $button->text());
        $this->assertCount(1, $button->filter('.' . $icon));
    }

    public function testEditDeleteAndWeekLinksAreAlwaysAvailable(): void
    {
        $page = $this->render();

        $this->assertSame('Edit activity', $page->filter('a.window[data-size="small"][href="activity/42/edit"]')->text());
        $this->assertSame('Do you really want to delete this activity?', $page->filter('button[data-runalyze-activity-action="delete"]')->attr('data-confirm'));
        $this->assertSame('<em>Show week</em><br>Wed, 15.01.2020', $page->filter('span[rel="tooltip"]')->attr('title'));
        $this->assertCount(1, $page->filter('span[rel="tooltip"] > a.week'));
    }

    public function testExportersAndPublicLinkAreEscaped(): void
    {
        $page = $this->render([
            'share_menu' => [
                'publicUrl' => 'https://example.test/shared/1?a=1&b="2"',
                'exporters' => [
                    [
                        'url' => 'https://social.example.test',
                        'name' => '<b>Social</b>',
                        'iconClass' => 'fa-social',
                        'isExternalLink' => true,
                    ],
                    [
                        'url' => 'activity/42/export/social/1',
                        'name' => 'HTML',
                        'iconClass' => 'fa-code',
                        'isExternalLink' => false,
                    ],
                ],
            ],
            'exporters' => [
                [
                    'url' => 'activity/42/export/file/1',
                    'extension' => 'tcx',
                    'iconClass' => 'fa-file',
                ],
            ],
        ]);

        $this->assertSame('https://example.test/shared/1?a=1&b="2"', $page->filterXPath('//a[i[contains(@class, "fa-link")]]')->attr('href'));
        $this->assertSame('<b>Social</b>', $page->filter('a[href="https://social.example.test"][target="_blank"]:not(.window)')->text());
        $this->assertSame('HTML', $page->filter('a.window[href="activity/42/export/social/1"]:not([target])')->text());
        $this->assertSame('as TCX', $page->filter('a[href="activity/42/export/file/1"]')->text());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function render(array $data = []): Crawler
    {
        return new Crawler($this->renderTemplate('activity/training_view/toolbar.html.twig', [
            'share_menu' => null,
            'exporters' => [],
            'tools' => [],
            'activity_id' => 42,
            'is_public' => false,
            'has_race_result' => false,
            'week_link' => new Markup('<a class="week" href="#">Week</a>', 'UTF-8'),
            'date' => 'Wed, 15.01.2020',
            ...$data,
        ]));
    }
}
