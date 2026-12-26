<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\DataBrowserLinker;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class DataBrowserLinkerTest extends TestCase
{
    public function testPrivateLinkOpensTheDataBrowserAndRestartsTheProgress(): void
    {
        $this->assertSame([
            'href' => 'call/call.DataBrowser.display.php?start=100&end=200&sport=42',
            'target' => 'data-browser-inner',
            'rel' => 'week-link',
            'restarts_pace' => true,
        ], new DataBrowserLinker()->range(100, 200, 42, 'week-link'));
    }

    public function testPublicLinkOpensThePublicListWithoutRelAndProgress(): void
    {
        $this->assertSame([
            'href' => '/athlete/example?start=100&end=200',
            'target' => 'publicList',
            'rel' => '',
            'restarts_pace' => false,
        ], new DataBrowserLinker('/athlete/example')->range(100, 200, rel: 'week-link'));
    }

    public function testMonthAndYearLinksCoverTheWholePeriod(): void
    {
        $linker = new DataBrowserLinker('/athlete/example');
        $time = LocalTime::fromString('2024-02-10 12:00:00')->getTimestamp();

        $this->assertSame($linker->range(
            LocalTime::fromString('2024-02-01 00:00:00')->getTimestamp(),
            LocalTime::fromString('2024-02-29 23:59:59')->getTimestamp(),
            42
        ), $linker->month($time, 42));
        $this->assertSame($linker->range(
            LocalTime::fromString('2024-01-01 00:00:00')->getTimestamp(),
            LocalTime::fromString('2024-12-31 23:59:59')->getTimestamp(),
            42
        ), $linker->year($time, 42));
    }

    public function testWeekLinkIsRenderedWithEscapedAddress(): void
    {
        $time = LocalTime::fromString('2024-01-03 12:00:00')->getTimestamp();
        $range = 'start=' . LocalTime::fromString('2024-01-01 00:00:00')->getTimestamp() . '&amp;end=' . LocalTime::fromString('2024-01-07 23:59:59')->getTimestamp();

        $this->assertSame(
            '<a class="ajax" href="call/call.DataBrowser.display.php?' . $range . '" target="data-browser-inner" rel="week-link" data-runalyze-restart-pace><i></i></a>',
            new DataBrowserLinker(weekStart: new WeekStart(new FakeTranslator(), WeekStart::MONDAY))->weekLink('<i></i>', $time)
        );
    }

    public function testWeekLinksUseExplicitWeekStartAcrossYearBoundary(): void
    {
        $translator = new FakeTranslator();
        $time = LocalTime::fromString('2024-01-01 12:00:00')->getTimestamp();

        $sunday = new DataBrowserLinker('/athlete/example', new WeekStart($translator, WeekStart::SUNDAY));
        $monday = new DataBrowserLinker(weekStart: new WeekStart($translator, WeekStart::MONDAY));

        $this->assertStringContainsString(
            '?start=' . LocalTime::fromString('2023-12-31 00:00:00')->getTimestamp() . '&amp;end=' . LocalTime::fromString('2024-01-06 23:59:59')->getTimestamp(),
            $sunday->weekLink('Week', $time)
        );
        $this->assertStringContainsString(
            '?start=' . LocalTime::fromString('2024-01-01 00:00:00')->getTimestamp() . '&amp;end=' . LocalTime::fromString('2024-01-07 23:59:59')->getTimestamp(),
            $monday->weekLink('Week', $time)
        );
    }
}
