<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset;

use App\Component\Dataset\CellTemplate;
use App\Tests\Component\Activity\RendersTemplatesTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Twig\Markup;

#[Group('default')]
final class CellTemplateTest extends TestCase
{
    use RendersTemplatesTrait;

    #[TestWith(['abcd', 'abcd'])]
    #[TestWith(['äbcde', '<span data-runalyze-tooltip title="äbcde">äb...</span>'])]
    #[TestWith(['<b>', '&lt;b&gt;'])]
    #[TestWith(['<b>bold', '<span data-runalyze-tooltip title="&lt;b&gt;bold">&lt;b...</span>'])]
    public function testOnlyTextsOfAtLeastTheGivenLengthAreShortened(string $text, string $expected): void
    {
        $this->assertSame($expected, $this->renderCell(CellTemplate::shortened($text, 5)));
    }

    #[TestWith(['', '<i class="fa fa-fw fa-cubes"></i>'])]
    #[TestWith(['"Shoes" & <u>', '<i class="fa fa-fw fa-cubes" data-runalyze-tooltip title="&quot;Shoes&quot; &amp; &lt;u&gt;"></i>'])]
    public function testIconHasAnEscapedTooltip(string $tooltip, string $expected): void
    {
        $this->assertSame($expected, $this->renderCell(CellTemplate::icon('fa-cubes', $tooltip)));
    }

    public function testLinkEscapesTextsButNotMarkup(): void
    {
        $this->assertSame('<a href="my/page">&lt;i&gt;</a>', $this->renderCell(CellTemplate::pageLink('my/page', '<i>')));
        $this->assertSame('<a href="my/page"><i></i></a>', $this->renderCell(CellTemplate::pageLink('my/page', new Markup('<i></i>', 'UTF-8'))));
    }
}
