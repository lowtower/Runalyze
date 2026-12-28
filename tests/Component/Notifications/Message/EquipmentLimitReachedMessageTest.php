<?php

declare(strict_types=1);

namespace App\Tests\Component\Notifications\Message;

use App\Component\Notifications\Message\EquipmentLimitReachedMessage;
use App\Component\Notifications\MessageType;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouterInterface;

#[Group('default')]
final class EquipmentLimitReachedMessageTest extends TestCase
{
    public function testTheMessageNamesTheEquipmentAndLinksToTheOverview(): void
    {
        $message = new EquipmentLimitReachedMessage('Racing shoes');
        $router = $this->createMock(RouterInterface::class);
        $router->expects($this->once())
            ->method('generate')
            ->with('equipment-overview')
            ->willReturn('/my/equipment/overview');

        $this->assertSame(MessageType::EquipmentLimitReached, $message->getMessageType());
        $this->assertSame('Racing shoes', $message->getData());
        $this->assertSame(
            'Your equipment "Racing shoes" has reached its maximal distance or duration.',
            $message->getText(new FakeTranslator())
        );
        $this->assertSame(30, $message->getLifetime());
        $this->assertTrue($message->hasLink());
        $this->assertTrue($message->isLinkInternal());
        $this->assertSame('/my/equipment/overview', $message->getLink($router));
        $this->assertSame('', $message->getWindowSizeForInternalLink());
    }
}
