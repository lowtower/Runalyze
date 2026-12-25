<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Repository;

use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\AnnouncementMessage;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\BackupReadyMessage;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\TemplateBasedMessage;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Notification;
use Runalyze\Bundle\CoreBundle\Repository\NotificationRepository;
use Symfony\Component\Clock\MockClock;
use Symfony\Contracts\Translation\TranslatorInterface;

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
     * @param int $createdAt [timestamp]
     * @param ?int $expirationAt [timestamp]
     */
    protected function insertMessageFor(Account $account, int $createdAt = 1_700_000_000, ?int $expirationAt = null): int
    {
        $notification = Notification::createFromMessage(
            new TemplateBasedMessage('../../../tests/CoreBundle/DataFixtures/messages/test-message.yml'),
            $account,
            $createdAt
        );
        $notification->setExpirationAt($expirationAt);

        $this->NotificationRepository->save($notification);

        return $this->idOf($notification);
    }

    public function testGlobalNotificationReachesOnlyUsableAccounts(): void
    {
        $this->getEmptyAccount()->setSuspended(true);
        $this->getEntityManager()->flush();
        $total = $this->getEntityManager()->getRepository(Account::class)->count([]);

        $this->assertSame($total - 1, $this->NotificationRepository->saveForAllAccounts($this->announcement('suspended')));
        $this->assertCount(1, $this->NotificationRepository->findAllFor($this->Account));
        $this->assertCount(0, $this->NotificationRepository->findAllFor($this->getEmptyAccount()));

        $this->getEmptyAccount()->setSuspended(false)->setActivationHash('hash');
        $this->getEntityManager()->flush();
        $this->assertSame($total - 1, $this->NotificationRepository->saveForAllAccounts($this->announcement('pending')));

        $this->getEmptyAccount()->setActivationHash('')->setLanguage('pl');
        $this->getEntityManager()->flush();
        $this->assertSame(1, $this->NotificationRepository->saveForAllAccounts($this->announcement('language'), 'pl'));
        $this->assertSame(0, $this->NotificationRepository->saveForAllAccounts($this->announcement('language'), 'ca'));

        $received = $this->NotificationRepository->findAllFor($this->getEmptyAccount());
        $this->assertCount(1, $received);
        $this->assertSame('language', $received[0]->getMessage()->getText($this->createStub(TranslatorInterface::class)));
        $this->assertFalse($received[0]->wasRead());
        $this->assertSame(1_700_000_000 + 5 * 86400, $received[0]->getExpirationAt());
    }

    public function testGlobalNotificationsAreGroupedAndDeletedTogether(): void
    {
        $recipients = $this->NotificationRepository->saveForAllAccounts($this->announcement('first'));
        $this->NotificationRepository->saveForAllAccounts($this->announcement('second', 1_700_000_100));
        $templateId = $this->insertMessageFor($this->Account, 1_600_000_000);
        $ownId = $this->idOf($this->saveOwnNotification());
        $this->NotificationRepository->markAsRead($this->NotificationRepository->findAllSince(1_700_000_050, $this->Account)[0]);

        $global = $this->NotificationRepository->findGlobal(10);

        $this->assertSame(['{"text":"second"}', '{"text":"first"}'], array_column(array_slice($global, 0, 2), 'data'));
        $this->assertSame([$recipients, $recipients, 1], array_column($global, 'recipients'));
        $this->assertSame([1, 0, 0], array_column($global, 'readers'));
        $this->assertSame($templateId, $global[2]['id']);
        $this->assertCount(1, $this->NotificationRepository->findGlobal(1));

        $this->assertSame(0, $this->NotificationRepository->deleteGlobal($ownId), 'a notification of a single account');
        $this->assertSame(0, $this->NotificationRepository->deleteGlobal(999_999));
        $this->assertSame($recipients, $this->NotificationRepository->deleteGlobal($global[1]['id']));
        $this->assertSame(1, $this->NotificationRepository->deleteGlobal($templateId));
        $this->assertSame(['{"text":"second"}'], array_column($this->NotificationRepository->findGlobal(10), 'data'));
        $this->assertCount(2, $this->NotificationRepository->findAllFor($this->getDefaultAccount()));
    }

    public function testRepeatedNotificationIsFound(): void
    {
        $this->NotificationRepository->saveForAllAccounts($this->announcement('text'));

        $this->assertTrue($this->NotificationRepository->existsSince($this->announcement('text'), 1_700_000_000));
        $this->assertFalse($this->NotificationRepository->existsSince($this->announcement('text'), 1_700_000_001));
        $this->assertFalse($this->NotificationRepository->existsSince($this->announcement('other'), 1_700_000_000));
    }

    private function announcement(string $text, int $createdAt = 1_700_000_000): Notification
    {
        return Notification::createUnassignedFromMessage(new AnnouncementMessage($text, '', 5), $createdAt);
    }

    private function saveOwnNotification(): Notification
    {
        $notification = Notification::createFromMessage(new BackupReadyMessage(), $this->Account, 1_700_000_000);
        $this->NotificationRepository->save($notification);

        return $notification;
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
        $this->NotificationRepository->markAsRead($this->findExisting(Notification::class, $readId));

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

        $this->NotificationRepository->markAsRead($this->findExisting(Notification::class, $idRead));

        $this->assertTrue($this->NotificationRepository->find($idRead)?->wasRead());
        $this->assertFalse($this->NotificationRepository->find($idNotRead)?->wasRead());
    }

    public function testMarkAllNotificationsAsRead(): void
    {
        $idFirst = $this->insertMessageFor($this->Account);
        $idSecond = $this->insertMessageFor($this->Account);
        $idOtherAccount = $this->insertMessageFor($this->getEmptyAccount());

        $this->NotificationRepository->markAllAsRead($this->Account);

        $this->assertTrue($this->NotificationRepository->find($idFirst)?->wasRead());
        $this->assertTrue($this->NotificationRepository->find($idSecond)?->wasRead());
        $this->assertFalse($this->NotificationRepository->find($idOtherAccount)?->wasRead());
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
