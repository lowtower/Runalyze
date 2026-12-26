<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Tests\Component\Activity\RendersTemplatesTrait;
use Twig\Markup;

#[Group('default')]
final class CellTemplateTest extends TestCase
{
    use RendersTemplatesTrait;

    #[TestWith(['abcd', 'abcd'])]
    #[TestWith(['äbcde', '<span rel="tooltip" title="äbcde">äb...</span>'])]
    #[TestWith(['<b>', '&lt;b&gt;'])]
    #[TestWith(['<b>bold', '<span rel="tooltip" title="&lt;b&gt;bold">&lt;b...</span>'])]
    public function testOnlyTextsOfAtLeastTheGivenLengthAreShortened(string $text, string $expected): void
    {
        $this->assertSame($expected, $this->renderCell(CellTemplate::shortened($text, 5)));
    }

    #[TestWith(['', '<i class="fa fa-fw fa-cubes"></i>'])]
    #[TestWith(['"Shoes" & <u>', '<i class="fa fa-fw fa-cubes" rel="tooltip" title="&quot;Shoes&quot; &amp; &lt;u&gt;"></i>'])]
    public function testIconHasAnEscapedTooltip(string $tooltip, string $expected): void
    {
        $this->assertSame($expected, $this->renderCell(CellTemplate::icon('fa-cubes', $tooltip)));
    }

    public function testLinkEscapesTextsButNotMarkup(): void
    {
        $this->assertSame('<a class="window" href="my/page">&lt;i&gt;</a>', $this->renderCell(CellTemplate::windowLink('my/page', '<i>')));
        $this->assertSame('<a class="window" href="my/page"><i></i></a>', $this->renderCell(CellTemplate::windowLink('my/page', new Markup('<i></i>', 'UTF-8'))));
    }
}
