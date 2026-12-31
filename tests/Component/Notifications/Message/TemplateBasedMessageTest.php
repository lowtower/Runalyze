<?php

declare(strict_types=1);

namespace App\Tests\Component\Notifications\Message;

use App\Component\Notifications\Message\TemplateBasedMessage;

final class TemplateBasedMessageTest extends \PHPUnit\Framework\TestCase
{
    public function testNonExistantTemplate(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TemplateBasedMessage('nonexistant.yml');
    }

    public function testSimpleTemplate(): void
    {
        $message = new TemplateBasedMessage('../../../tests/DataFixtures/messages/test-message.yml');

        $this->assertTrue($message->hasLink());
        $this->assertSame('foobar', $message->getText());
        $this->assertSame('https://github.com/lowtower/Runalyze', $message->getLink());
        $this->assertFalse($message->isLinkInternal());
    }
}
