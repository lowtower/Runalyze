<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Html;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Html\MessageRenderer;

#[Group('default')]
final class MessageRendererTest extends TestCase
{
    public function testMessagesKeepTheirMarkup(): void
    {
        $this->assertSame('<p class="info"><b>text</b></p>', MessageRenderer::info('<b>text</b>'));
        $this->assertSame('<p class="error"><b>text</b></p>', MessageRenderer::error('<b>text</b>'));
        $this->assertSame('<p class="warning"><b>text</b></p>', MessageRenderer::warning('<b>text</b>'));
        $this->assertSame('<p class="okay"><b>text</b></p>', MessageRenderer::okay('<b>text</b>'));
    }
}
