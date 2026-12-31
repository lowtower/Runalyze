<?php

declare(strict_types=1);

namespace App\Tests\Component\Html;

use App\Component\Html\TooltipRenderer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class TooltipRendererTest extends TestCase
{
    public function testEmptyTooltipDoesNotModifyMarkupByDefault(): void
    {
        $this->assertSame('', TooltipRenderer::attributes(''));
        $this->assertSame('<i></i>', TooltipRenderer::wrap('<i></i>', ''));
        $this->assertSame('data-runalyze-tooltip title=""', TooltipRenderer::attributes('', renderEmpty: true));
        $this->assertSame('<span data-runalyze-tooltip title=""><i></i></span>', TooltipRenderer::wrap('<i></i>', '', renderEmpty: true));
    }

    public function testWrapPreservesMarkupAndEncodesTooltipForAnHtmlAttribute(): void
    {
        $this->assertSame(
            '<span data-runalyze-tooltip title="A &amp; B &lt;br&gt;&lt;em&gt;&quot;C&quot;&lt;/em&gt;"><i></i></span>',
            TooltipRenderer::wrap('<i></i>', 'A & B <br><em>"C"</em>')
        );
    }

    public function testExplicitPositionProducesSeparateAttributes(): void
    {
        $this->assertSame('data-runalyze-tooltip title="Text" class="atLeft"', TooltipRenderer::attributes('Text', TooltipRenderer::POSITION_LEFT));
        $this->assertSame('data-runalyze-tooltip title="Text" class="atRight"', TooltipRenderer::attributes('Text', TooltipRenderer::POSITION_RIGHT));
        $this->assertSame('data-runalyze-tooltip title="Text" class="atRight&quot; onclick=&quot;bad"', TooltipRenderer::attributes('Text', 'atRight" onclick="bad'));
    }

    public function testAlreadyEncodedContentCanBePreservedWithoutLeavingRawAmpersands(): void
    {
        $content = 'A & B&nbsp;&lt;em&gt;C&lt;/em&gt; &#34; &apos;';

        $this->assertSame(
            'data-runalyze-tooltip title="A &amp; B&amp;nbsp;&amp;lt;em&amp;gt;C&amp;lt;/em&amp;gt; &amp;#34; &amp;apos;"',
            TooltipRenderer::attributes($content)
        );
        $this->assertSame(
            'data-runalyze-tooltip title="A &amp; B&nbsp;&lt;em&gt;C&lt;/em&gt; &#34; &apos;"',
            TooltipRenderer::attributes($content, doubleEncode: false)
        );
    }

    public function testRawQuotesAndUnsupportedEntitiesCannotBreakTheAttribute(): void
    {
        $this->assertSame(
            'data-runalyze-tooltip title="&quot; onmouseover=&quot;bad &amp;unknown;"',
            TooltipRenderer::attributes('" onmouseover="bad &unknown;', doubleEncode: false)
        );
    }
}
