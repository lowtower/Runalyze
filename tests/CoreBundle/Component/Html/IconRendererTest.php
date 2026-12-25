<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Html;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Html\IconRenderer;

#[Group('default')]
final class IconRendererTest extends TestCase
{
    public function testFontAwesomeIcon(): void
    {
        $this->assertSame('<i class="fa fa-fw fa-trophy"></i>', IconRenderer::render('fa-trophy'));
        $this->assertSame('<i class="fa fa-fw far fa-clock" rel="tooltip" title="A&lt;br&gt;B"></i>', IconRenderer::render('far fa-clock', 'A<br>B'));
    }

    public function testClassesAndTooltipCannotAddAttributes(): void
    {
        $this->assertSame(
            '<i class="a&quot; onclick=&quot;b" rel="tooltip" title="c&quot; onclick=&quot;d"><b></b></i>',
            IconRenderer::renderElement('a" onclick="b', 'c" onclick="d', '<b></b>')
        );
    }
}
