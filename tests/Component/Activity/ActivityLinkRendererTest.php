<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity;

use App\Component\Activity\ActivityLinker;
use App\Component\Activity\ActivityLinkRenderer;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Configuration\Parameter\WeekStart;
use App\Component\Sport\SportDetails;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class ActivityLinkRendererTest extends TestCase
{
    public function testActivityLinkPreservesHtmlLabelAndNavigation(): void
    {
        $this->assertSame(
            '<a class="training " href="activity/42" rel="42"><i></i></a>',
            ActivityLinkRenderer::link(42, '<i></i>')
        );
    }

    public function testActivityLinkerUsesExplicitWeekStartAndPreservesActivityUrls(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityDetails([
            'id' => 42,
            'time' => mktime(12, 0, 0, 1, 4, 2024),
            's' => 1800,
        ], $translator);
        $linker = new ActivityLinker($activity, new WeekStart($translator, WeekStart::SUNDAY));

        $this->assertSame('activity/42/edit', $linker->editUrl());
        $this->assertSame('activity/42/elevation-correction', $linker->urlToElevationCorrection());
        $this->assertSame('activity/42/elevation-info', $linker->urlToElevationInfo());
        $this->assertSame('activity/42/climb-score', $linker->urlToClimbScore());
        $this->assertSame('activity/42/vo2max-info?foo=bar', $linker->urlToVO2maxinfo('foo=bar'));
        $this->assertSame('activity/42/splits-info?foo=bar', $linker->urlToRoundsInfo('foo=bar'));
        $this->assertSame(ActivityLinkRenderer::link(42, '<i></i>'), $linker->link('<i></i>'));
        $this->assertSame(ActivityLinker::editLink(42), $linker->smallEditLink());
        $this->assertStringContainsString(
            '?start=' . gmmktime(0, 0, 0, 12, 31, 2023) . '&amp;end=' . gmmktime(23, 59, 59, 1, 6, 2024),
            $linker->weekLink('Week')
        );
        $sport = new SportDetails(id: 7, name: 'Running', iconClass: 'fa-running');
        $markup = $linker->linkWithSportIcon($sport);
        $this->assertStringContainsString('href="activity/42"', $markup);
        $this->assertStringContainsString('Running: 30:00', $markup);
    }
}
