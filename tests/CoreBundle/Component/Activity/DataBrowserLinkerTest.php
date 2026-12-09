<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\DataBrowserLinker;
use Runalyze\Tests\Fake\FakeTranslator;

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

    public function testRelAttributeIsEscaped(): void
    {
        $this->assertStringContainsString(
            'rel="week&quot; onclick=&quot;bad"',
            new DataBrowserLinker(new FakeTranslator())->link('Week', 100, 200, rel: 'week" onclick="bad')
        );
    }
}
