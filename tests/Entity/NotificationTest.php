<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Component\Notifications\Message\BackupReadyMessage;
use App\Component\Notifications\Message\PosterGeneratedMessage;
use App\Entity\Account;
use App\Entity\Notification;
use DateTime;
use DateTimeZone;
use InvalidArgumentException;
use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[Group('default')]
final class NotificationTest extends TestCase
{
    protected Notification $Notification;

    private string $previousTimezone;

    protected function setUp(): void
    {
        $this->previousTimezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        $this->Notification = new Notification(0);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->previousTimezone);
    }

    public function testExplicitCreationTimestampCanBeZero(): void
    {
        $this->assertSame(0, $this->Notification->getCreatedAt());
    }

    public function testMessageCreationUsesExplicitTimestampForLifetime(): void
    {
        $account = new Account(0);
        $createdAt = new DateTime('2026-03-28 10:00:00', new DateTimeZone('Europe/Berlin'))->getTimestamp();
        $expirationAt = new DateTime('2026-04-02 10:00:00', new DateTimeZone('Europe/Berlin'))->getTimestamp();
        $notification = Notification::createFromMessage(new BackupReadyMessage(), $account, $createdAt);

        $this->assertSame($createdAt, $notification->getCreatedAt());
        $this->assertSame($expirationAt, $notification->getExpirationAt());
        $this->assertSame($account, $notification->getAccount());
        $this->assertFalse($notification->wasRead());
    }

    public function testUnassignedMessageCanBeAssignedToAnAccount(): void
    {
        $message = new BackupReadyMessage();
        $notification = Notification::createUnassignedFromMessage($message, 0);
        $account = new Account(0);

        $this->assertSame(0, $notification->getCreatedAt());
        $this->assertSame($message->getMessageType(), $notification->getMessageType());
        $this->assertSame($message->getData(), $notification->getData());
        $this->assertFalse($notification->wasRead());
        $this->assertSame($account, $notification->setAccount($account)->getAccount());
    }

    public function testReadStateCanBeSetAndCleared(): void
    {
        $this->assertFalse($this->Notification->wasRead());
        $this->assertSame($this->Notification, $this->Notification->setRead());
        $this->assertTrue($this->Notification->wasRead());
        $this->assertSame($this->Notification, $this->Notification->setRead(false));
        $this->assertFalse($this->Notification->wasRead());
    }

    public function testNewNotificationHasNoId(): void
    {
        $this->assertNull($this->Notification->getId());
    }

    public function testPosterMessageIsRestoredWithItsOriginalState(): void
    {
        $message = new PosterGeneratedMessage(PosterGeneratedMessage::STATE_FAILED);
        $notification = Notification::createFromMessage($message, new Account(0), 0);

        $restored = $notification->getMessage();

        $this->assertInstanceOf(PosterGeneratedMessage::class, $restored);
        $this->assertSame($message->getData(), $restored->getData());
        $this->assertFalse($restored->hasLink());
        $this->assertSame('page', $restored->getWindowSizeForInternalLink());
    }

    public function testBackupMessageIsRestored(): void
    {
        $notification = Notification::createFromMessage(new BackupReadyMessage(), new Account(0), 0);

        $this->assertInstanceOf(BackupReadyMessage::class, $notification->getMessage());
        $this->assertSame('page', $notification->getMessage()->getWindowSizeForInternalLink());
    }

    public function testUnknownMessageTypeIsRejected(): void
    {
        new ReflectionProperty(Notification::class, 'messageType')->setValue($this->Notification, 99);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Given notification is of unknown type.');

        $this->Notification->getMessage();
    }

    public function testSetLifetime(): void
    {
        $timezone = new DateTimeZone('Europe/Berlin');
        $createdAt = new DateTime('2026-06-15 10:00:00', $timezone)->getTimestamp();

        $this->Notification->setCreatedAt($createdAt);
        $this->Notification->setLifetime(2);

        $created = new DateTime('@' . $createdAt)->setTimezone($timezone);
        $expiration = new DateTime('@' . $this->Notification->getExpirationAt())->setTimezone($timezone);

        $this->assertSame('+2 days', $created->diff($expiration)->format('%R%a days'));
        $this->assertSame($created->format('H:i:s'), $expiration->format('H:i:s'));
    }

    #[DataProvider('dstTransitionProvider')]
    public function testSetLifetimeAcrossDstTransition(string $createdAtString): void
    {
        $timezone = new DateTimeZone('Europe/Berlin');
        $createdAt = new DateTime($createdAtString, $timezone)->getTimestamp();

        $this->Notification->setCreatedAt($createdAt);
        $this->Notification->setLifetime(2);

        $created = new DateTime('@' . $createdAt)->setTimezone($timezone);
        $expiration = new DateTime('@' . $this->Notification->getExpirationAt())->setTimezone($timezone);

        $this->assertSame('+2 days', $created->diff($expiration)->format('%R%a days'));

        $this->assertSame($created->format('H:i:s'), $expiration->format('H:i:s'));
    }

    /**
     * @return Iterator<string, array<string>>
     */
    public static function dstTransitionProvider(): Iterator
    {
        yield 'Start summertime (28.-30.03.2026)' => ['2026-03-28 10:00:00'];
        yield 'End summertime (23.-25.10.2026)' => ['2026-10-23 10:00:00'];
        yield 'Without time change' => ['2026-06-15 10:00:00'];
    }

    public function testSetExpirationAtWithZeroIsNotTreatedAsNoExpiration(): void
    {
        $this->Notification->setExpirationAt(0);

        $this->assertSame(0, $this->Notification->getExpirationAt());
    }

    public function testSetExpirationAtWithNullClearsTheExpiration(): void
    {
        $this->Notification->setExpirationAt(100);
        $this->Notification->setExpirationAt();

        $this->assertNull($this->Notification->getExpirationAt());
    }

    public function testSetExpirationAtWithPositiveTimestampIsStoredUnchanged(): void
    {
        $this->Notification->setExpirationAt(1700000000);

        $this->assertSame(1700000000, $this->Notification->getExpirationAt());
    }
}
