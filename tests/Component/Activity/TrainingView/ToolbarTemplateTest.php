<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\TrainingView;

use App\Tests\Component\Activity\RendersApplicationTemplatesTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;

#[Group('requiresKernel')]
final class ToolbarTemplateTest extends KernelTestCase
{
    use RendersApplicationTemplatesTrait;

    #[TestWith(['splits', 'splits-info'])]
    #[TestWith(['vo2max', 'vo2max-info'])]
    #[TestWith(['elevation', 'elevation-info'])]
    #[TestWith(['climb_score', 'climb-score'])]
    #[TestWith(['time_series', 'time-series-info'])]
    #[TestWith(['sub_segments', 'sub-segments-info'])]
    public function testOnlyAvailableToolsAreLinked(string $tool, string $path): void
    {
        $menu = $this->render([
            'tools' => [$tool],
        ])->filterXPath('//details[@data-runalyze-menu and not(@open)][summary[@aria-label="Tools"]/i[contains(@class, "fa-magic")]]');
        $this->assertCount(1, $menu);
        $links = $menu->filter('ul[data-runalyze-menu-content] a');

        $this->assertSame(['activity/42/' . $path], $links->extract(['href']));
        $this->assertCount(0, $links->filter('a.window, a[data-size]'));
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

        $this->assertSame($label, $page->filter('a[href="race-results/42"]')->text());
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

    public function testEditAndDeleteAreAlwaysAvailable(): void
    {
        $page = $this->render();

        $this->assertSame('Edit activity', $page->filter('a:not(.window):not([data-size])[href="activity/42/edit"]')->text());
        $this->assertSame('Do you really want to delete this activity?', $page->filter('button[data-runalyze-activity-action="delete"]')->attr('data-confirm'));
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
        $this->assertSame('HTML', $page->filter('a:not(.window)[href="activity/42/export/social/1"]:not([target])')->text());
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
            ...$data,
        ]));
    }
}
