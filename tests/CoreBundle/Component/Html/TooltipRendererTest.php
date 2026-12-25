<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Html;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;

#[Group('default')]
final class TooltipRendererTest extends TestCase
{
    public function testEmptyTooltipDoesNotModifyMarkupByDefault(): void
    {
        $this->assertSame('', TooltipRenderer::attributes(''));
        $this->assertSame('<i></i>', TooltipRenderer::wrap('<i></i>', ''));
        $this->assertSame('rel="tooltip" title=""', TooltipRenderer::attributes('', renderEmpty: true));
        $this->assertSame('<span rel="tooltip" title=""><i></i></span>', TooltipRenderer::wrap('<i></i>', '', renderEmpty: true));
    }

    public function testWrapPreservesMarkupAndEncodesTooltipForAnHtmlAttribute(): void
    {
        $this->assertSame(
            '<span rel="tooltip" title="A &amp; B &lt;br&gt;&lt;em&gt;&quot;C&quot;&lt;/em&gt;"><i></i></span>',
            TooltipRenderer::wrap('<i></i>', 'A & B <br><em>"C"</em>')
        );
    }

    public function testExplicitPositionProducesSeparateAttributes(): void
    {
        $this->assertSame('rel="tooltip" title="Text" class="atLeft"', TooltipRenderer::attributes('Text', TooltipRenderer::POSITION_LEFT));
        $this->assertSame('rel="tooltip" title="Text" class="atRight"', TooltipRenderer::attributes('Text', TooltipRenderer::POSITION_RIGHT));
        $this->assertSame('rel="tooltip" title="Text" class="atRight&quot; onclick=&quot;bad"', TooltipRenderer::attributes('Text', 'atRight" onclick="bad'));
    }

    public function testAlreadyEncodedContentCanBePreservedWithoutLeavingRawAmpersands(): void
    {
        $content = 'A & B&nbsp;&lt;em&gt;C&lt;/em&gt; &#34; &apos;';

        $this->assertSame(
            'rel="tooltip" title="A &amp; B&amp;nbsp;&amp;lt;em&amp;gt;C&amp;lt;/em&amp;gt; &amp;#34; &amp;apos;"',
            TooltipRenderer::attributes($content)
        );
        $this->assertSame(
            'rel="tooltip" title="A &amp; B&nbsp;&lt;em&gt;C&lt;/em&gt; &#34; &apos;"',
            TooltipRenderer::attributes($content, doubleEncode: false)
        );
    }

    public function testRawQuotesAndUnsupportedEntitiesCannotBreakTheAttribute(): void
    {
        $this->assertSame(
            'rel="tooltip" title="&quot; onmouseover=&quot;bad &amp;unknown;"',
            TooltipRenderer::attributes('" onmouseover="bad &unknown;', doubleEncode: false)
        );
    }

    public function testOnlyTextsOfAtLeastTheGivenLengthAreShortened(): void
    {
        $this->assertSame('abcd', TooltipRenderer::shorten('abcd', 5));
        $this->assertSame('<span rel="tooltip" title="äbcde">äb...</span>', TooltipRenderer::shorten('äbcde', 5));
    }

    public function testShortenedTextIsEscaped(): void
    {
        $this->assertSame('&lt;b&gt;', TooltipRenderer::shorten('<b>', 5));
        $this->assertSame('<span rel="tooltip" title="&lt;b&gt;bold">&lt;b...</span>', TooltipRenderer::shorten('<b>bold', 5));
    }
}
