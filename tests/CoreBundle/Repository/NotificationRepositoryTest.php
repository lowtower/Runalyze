<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Repository;

use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\TemplateBasedMessage;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Notification;
use Runalyze\Bundle\CoreBundle\Repository\NotificationRepository;
use Symfony\Component\Clock\MockClock;

#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class NotificationRepositoryTest extends AbstractRepositoryTestCase
{
    protected NotificationRepository $NotificationRepository;

    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->NotificationRepository = $this->getEntityManager()
            ->getRepository(Notification::class);
        $this->Account = $this->getDefaultAccount();
    }

    /**
     * @param ?int $createdAt [timestamp]
     * @param ?int $expirationAt [timestamp]
     */
    protected function insertMessageFor(Account $account, ?int $createdAt = null, ?int $expirationAt = null): int
    {
        $notification = Notification::createFromMessage(
            new TemplateBasedMessage('../../../tests/CoreBundle/DataFixtures/messages/test-message.yml'),
            $account
        );

        if ($createdAt !== null) {
            $notification->setCreatedAt($createdAt);
            $notification->setExpirationAt($expirationAt);
        }

        $this->NotificationRepository->save($notification);

        return $notification->getId();
    }

    public function testFindAllForNotifications(): void
    {
        $this->insertMessageFor($this->Account);
        $this->insertMessageFor($this->getEmptyAccount());
        $this->insertMessageFor($this->Account);
        $this->insertMessageFor($this->Account);

        $this->assertCount(3, $this->NotificationRepository->findAllFor($this->Account));
        $this->assertCount(1, $this->NotificationRepository->findAllFor($this->getEmptyAccount()));
    }

    public function testFindAllReturnsNotificationsAcrossAllAccounts(): void
    {
        $this->insertMessageFor($this->Account);
        $this->insertMessageFor($this->getEmptyAccount());
        $this->insertMessageFor($this->Account);

        $this->assertCount(3, $this->NotificationRepository->findAll());
    }

    public function testFindAllNotificationsSince(): void
    {
        $this->insertMessageFor($this->Account, 10);
        $this->insertMessageFor($this->Account, 20);
        $this->insertMessageFor($this->Account, 30);

        $this->assertCount(3, $this->NotificationRepository->findAllSince(5, $this->Account));
        $this->assertCount(2, $this->NotificationRepository->findAllSince(15, $this->Account));
        $this->assertCount(1, $this->NotificationRepository->findAllSince(25, $this->Account));
        $this->assertCount(0, $this->NotificationRepository->findAllSince(35, $this->Account));
    }

    public function testUnreadPollingIncludesLateNotificationsWithOlderAndEqualTimestamps(): void
    {
        $firstId = $this->insertMessageFor($this->Account, 20);
        $readId = $this->insertMessageFor($this->Account, 10);
        $this->insertMessageFor($this->getEmptyAccount(), 20);
        $this->NotificationRepository->markAsRead($this->NotificationRepository->find($readId));

        $this->assertSame([$firstId], array_map(
            static fn (Notification $notification): ?int => $notification->getId(),
            $this->NotificationRepository->findAllSince(1, $this->Account)
        ));

        $olderId = $this->insertMessageFor($this->Account, 10);
        $sameTimeId = $this->insertMessageFor($this->Account, 20);

        $ids = array_map(
            static fn (Notification $notification): ?int => $notification->getId(),
            $this->NotificationRepository->findAllSince(1, $this->Account)
        );

        $this->assertEqualsCanonicalizing([$firstId, $olderId, $sameTimeId], $ids);
    }

    public function testMarkSingleNotificationAsRead(): void
    {
        $idRead = $this->insertMessageFor($this->Account);
        $idNotRead = $this->insertMessageFor($this->Account);

        $this->NotificationRepository->markAsRead($this->NotificationRepository->find($idRead));

        $this->assertTrue($this->NotificationRepository->find($idRead)->wasRead());
        $this->assertFalse($this->NotificationRepository->find($idNotRead)->wasRead());
    }

    public function testMarkAllNotificationsAsRead(): void
    {
        $idFirst = $this->insertMessageFor($this->Account);
        $idSecond = $this->insertMessageFor($this->Account);
        $idOtherAccount = $this->insertMessageFor($this->getEmptyAccount());

        $this->NotificationRepository->markAllAsRead($this->Account);

        $this->assertTrue($this->NotificationRepository->find($idFirst)->wasRead());
        $this->assertTrue($this->NotificationRepository->find($idSecond)->wasRead());
        $this->assertFalse($this->NotificationRepository->find($idOtherAccount)->wasRead());
    }

    public function testRemovingExpiredNotifications(): void
    {
        $clock = new MockClock('2026-03-29 10:00:00 Europe/Berlin');
        $registry = self::getContainer()->get('doctrine');
        $this->assertInstanceOf(ManagerRegistry::class, $registry);
        $repository = new NotificationRepository($registry, $clock);
        $now = $clock->now()->getTimestamp();

        $idFirst = $this->insertMessageFor($this->Account, 0, $now - 1);
        $idZero = $this->insertMessageFor($this->Account, 0, 0);
        $idAtCutoff = $this->insertMessageFor($this->Account, 0, $now);
        $idRecent = $this->insertMessageFor($this->Account, 0, $now + 1);
        $idWithoutExpiration = $this->insertMessageFor($this->Account, 0);
        $idOtherAccount = $this->insertMessageFor($this->getEmptyAccount(), 0, $now - 1);

        $this->assertSame(3, $repository->removeExpiredNotifications());

        $this->assertNull($repository->find($idFirst));
        $this->assertNull($repository->find($idZero));
        $this->assertNull($repository->find($idOtherAccount));
        $this->assertInstanceOf(Notification::class, $repository->find($idAtCutoff));
        $this->assertInstanceOf(Notification::class, $repository->find($idRecent));
        $this->assertInstanceOf(Notification::class, $repository->find($idWithoutExpiration));

        $clock->sleep(1);

        $this->assertSame(1, $repository->removeExpiredNotifications());
        $this->assertNull($repository->find($idAtCutoff));
        $this->assertInstanceOf(Notification::class, $repository->find($idRecent));
        $this->assertInstanceOf(Notification::class, $repository->find($idWithoutExpiration));

        $clock->sleep(1);

        $this->assertSame(1, $repository->removeExpiredNotifications());
        $this->assertNull($repository->find($idRecent));
        $this->assertInstanceOf(Notification::class, $repository->find($idWithoutExpiration));
    }
}
