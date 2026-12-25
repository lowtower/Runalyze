<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Notifications\Message;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\AnnouncementMessage;
use Runalyze\Bundle\CoreBundle\Component\Notifications\MessageFactory;
use Runalyze\Bundle\CoreBundle\Entity\Notification;

#[Group('default')]
final class AnnouncementMessageTest extends TestCase
{
    public function testMessageIsRestoredFromTheNotification(): void
    {
        $notification = Notification::createUnassignedFromMessage(
            new AnnouncementMessage('Größeres Update 🎉 "heute"', 'https://example.org/a?b=1&c=2', 7),
            1_700_000_000
        );

        $message = new MessageFactory()->getMessage($notification);

        $this->assertInstanceOf(AnnouncementMessage::class, $message);
        $this->assertSame('Größeres Update 🎉 "heute"', $message->getText());
        $this->assertTrue($message->hasLink());
        $this->assertSame('https://example.org/a?b=1&c=2', $message->getLink());
        $this->assertFalse($message->isLinkInternal());
        $this->assertSame('', $message->getWindowSizeForInternalLink());
        $this->assertSame(1_700_000_000 + 7 * 86400, $notification->getExpirationAt());
    }

    public function testDataOnlyContainsCharactersThatTheColumnCanStore(): void
    {
        $data = new AnnouncementMessage('ä€🎉')->getData();

        $this->assertSame('{"text":"ä€\ud83c\udf89"}', $data);
        $this->assertDoesNotMatchRegularExpression('~[\x{10000}-\x{10FFFF}]~u', $data);
    }

    public function testMessageWithoutLink(): void
    {
        $this->assertFalse(new AnnouncementMessage('text')->hasLink());
    }

    #[TestWith([''])]
    #[TestWith(['no json'])]
    #[TestWith(['"text"'])]
    #[TestWith(['{"text":["a"],"link":1}'])]
    public function testUnreadableDataLeadsToAnEmptyMessage(string $data): void
    {
        $message = AnnouncementMessage::fromData($data);

        $this->assertSame('', $message->getText());
        $this->assertFalse($message->hasLink());
    }

    public function testSizeIsLimitedByTheColumn(): void
    {
        $this->assertTrue(new AnnouncementMessage(str_repeat('a', 244))->isStorable());
        $this->assertFalse(new AnnouncementMessage(str_repeat('a', 245))->isStorable());
        $this->assertFalse(new AnnouncementMessage(str_repeat('ä', 123))->isStorable());
    }
}
