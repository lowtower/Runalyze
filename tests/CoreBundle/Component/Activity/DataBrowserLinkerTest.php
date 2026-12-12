<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\DataBrowserLinker;
use Runalyze\Parameter\Application\WeekStart;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Util\LocalTime;

#[Group('default')]
final class DataBrowserLinkerTest extends TestCase
{
    public function testPrivateLinkPreservesNavigationAndRestartsProgressDeclaratively(): void
    {
        $markup = new DataBrowserLinker(new FakeTranslator())->link('<i></i>', 100, 200, 'A & "B"', 'week-link', 42);

        $this->assertSame(
            '<a class="ajax" href="call/call.DataBrowser.display.php?start=100&amp;end=200&amp;sport=42" target="data-browser-inner" rel="week-link" title="A &amp; &quot;B&quot;" data-runalyze-restart-pace><i></i></a>',
            $markup
        );
    }

    public function testPublicLinkDoesNotRestartProgressOrRetainThePrivateRel(): void
    {
        $markup = new DataBrowserLinker(new FakeTranslator(), '/athlete/example')->link('Week', 100, 200, '', 'week-link');

        $this->assertSame(
            '<a class="ajax" href="/athlete/example?start=100&amp;end=200" target="publicList" rel="">Week</a>',
            $markup
        );
    }

    public function testWeekLinksUseExplicitWeekStartAcrossYearBoundary(): void
    {
        $translator = new FakeTranslator();
        $time = LocalTime::fromString('2024-01-01 12:00:00')->getTimestamp();

        $sunday = new DataBrowserLinker($translator, '/athlete/example', new WeekStart(WeekStart::SUNDAY, $translator));
        $monday = new DataBrowserLinker($translator, weekStart: new WeekStart(WeekStart::MONDAY, $translator));

        $this->assertStringContainsString(
            '?start=' . LocalTime::fromString('2023-12-31 00:00:00')->getTimestamp() . '&amp;end=' . LocalTime::fromString('2024-01-06 23:59:50')->getTimestamp(),
            $sunday->weekLink('Week', $time, false)
        );
        $this->assertStringContainsString(
            '?start=' . LocalTime::fromString('2024-01-01 00:00:00')->getTimestamp() . '&amp;end=' . LocalTime::fromString('2024-01-07 23:59:50')->getTimestamp(),
            $monday->weekLink('Week', $time, false)
        );
    }

    public function testRelAttributeIsEscaped(): void
    {
        $this->assertStringContainsString(
            'rel="week&quot; onclick=&quot;bad"',
            new DataBrowserLinker(new FakeTranslator())->link('Week', 100, 200, rel: 'week" onclick="bad')
        );
    }
}
