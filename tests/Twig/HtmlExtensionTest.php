<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\HtmlExtension;

final class HtmlExtensionTest extends \PHPUnit\Framework\TestCase
{
    protected HtmlExtension $Html;

    protected function setUp(): void
    {
        $this->Html = new HtmlExtension();
    }

    public function testAddingNoBreakSpaceCharacters(): void
    {
        $this->assertSame('test&nbsp;foo&nbsp;&nbsp;bar', $this->Html->nbsp('test foo  bar'));
    }
}
