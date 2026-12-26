<?php

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Component\Notifications\MessageType;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Notification;
use Symfony\Component\Clock\ClockInterface;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    /**
     * Types that are not caused by the account itself.
     */
    private const array GLOBAL_TYPES = [
        MessageType::TemplateBased,
        MessageType::Announcement,
    ];

    public function __construct(
        ManagerRegistry $registry,
        private readonly ClockInterface $clock
    ) {
        parent::__construct($registry, Notification::class);
    }

    /**
     * @return Notification[]
     */
    public function findAllFor(Account $account): array
    {
        return $this->findAllSince(null, $account);
    }

    /**
     * @return Notification[]
     */
    public function findAllSince(?int $timestamp, Account $account): array
    {
        $queryBuilder = $this->createQueryBuilder('n')
            ->where('n.account = :account')
            ->setParameter('account', $account)
            ->orderBy('n.createdAt', \SortDirection::Descending);

        if ($timestamp !== null && $timestamp !== 0) {
            $queryBuilder
                ->andWhere('n.wasRead = 0') // Only necessary as long as headline menu is filled via request with $timestamp = 1
                ->andWhere('n.createdAt > :time')
                ->setParameter('time', $timestamp)
                ->orderBy('n.createdAt', \SortDirection::Ascending);
        }

        return $queryBuilder->getQuery()
            ->getResult();
    }

    public function markAsRead(Notification $notification): void
    {
        $this->save($notification->setRead());
    }

    public function markAllAsRead(Account $account): void
    {
        $this->createQueryBuilder('n')
            ->update()
            ->set('n.wasRead', true)
            ->where('n.account = :account')
            ->setParameter('account', $account)
            ->getQuery()
            ->execute();

        $this->getEntityManager()->clear();
    }

    public function removeExpiredNotifications(): int
    {
        $numDeleted = $this->createQueryBuilder('n')
            ->delete()
            ->where('n.expirationAt < :time')
            ->setParameter('time', $this->clock->now()->getTimestamp())
            ->getQuery()
            ->execute();

        $this->getEntityManager()->clear();

        return $numDeleted;
    }

    /**
     * Notifications that were sent to many accounts at once, one entry for all of them.
     *
     * @return list<array{id: int, messageType: int, data: string, createdAt: int, expirationAt: ?int, recipients: int, readers: int}>
     */
    public function findGlobal(int $limit): array
    {
        $rows = $this->createQueryBuilder('n')
            ->select('MIN(n.id) AS id', 'n.messageType', 'n.data', 'n.createdAt', 'n.expirationAt', 'COUNT(n.id) AS recipients')
            ->addSelect('SUM(CASE WHEN n.wasRead = 1 THEN 1 ELSE 0 END) AS readers')
            ->where('n.messageType IN (:types)')
            ->setParameter('types', self::GLOBAL_TYPES)
            ->groupBy('n.messageType', 'n.data', 'n.createdAt', 'n.expirationAt')
            ->orderBy('n.createdAt', \SortDirection::Descending)
            ->addOrderBy('id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'messageType' => (int) $row['messageType'],
                'data' => (string) $row['data'],
                'createdAt' => (int) $row['createdAt'],
                'expirationAt' => $row['expirationAt'] === null ? null : (int) $row['expirationAt'],
                'recipients' => (int) $row['recipients'],
                'readers' => (int) $row['readers'],
            ],
            $rows
        ));
    }

    /**
     * Deletes a notification for all accounts that received it at the same time.
     *
     * @return int number of accounts
     */
    public function deleteGlobal(int $id): int
    {
        $notification = $this->find($id);

        if (! $notification instanceof Notification || ! in_array($notification->getMessageType(), self::GLOBAL_TYPES, true)) {
            return 0;
        }

        $deleted = $this->createQueryBuilder('n')
            ->delete()
            ->where('n.messageType = :type')
            ->andWhere('n.data = :data')
            ->andWhere('n.createdAt = :createdAt')
            ->setParameter('type', $notification->getMessageType())
            ->setParameter('data', $notification->getData())
            ->setParameter('createdAt', $notification->getCreatedAt())
            ->getQuery()
            ->execute();

        $this->getEntityManager()->clear();

        return $deleted;
    }

    public function existsSince(Notification $notification, int $timestamp): bool
    {
        return $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->where('n.messageType = :type')
            ->andWhere('n.data = :data')
            ->andWhere('n.createdAt >= :timestamp')
            ->setParameter('type', $notification->getMessageType())
            ->setParameter('data', $notification->getData())
            ->setParameter('timestamp', $timestamp)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * Creates the notification for all activated accounts that are not suspended.
     *
     * @return int number of accounts
     */
    public function saveForAllAccounts(Notification $notification, ?string $language = null): int
    {
        $entityManager = $this->getEntityManager();
        $sql = sprintf(
            'INSERT INTO %s (messageType, createdAt, expirationAt, data, wasRead, account_id) '
            . 'SELECT ?, ?, ?, ?, 0, a.id FROM %s a '
            . "WHERE (a.activation_hash IS NULL OR a.activation_hash = '') AND a.suspended = 0",
            $this->getClassMetadata()->getTableName(),
            $entityManager->getClassMetadata(Account::class)->getTableName()
        );
        $parameters = [
            $notification->getMessageType()
                ->value,
            $notification->getCreatedAt(),
            $notification->getExpirationAt(),
            $notification->getData(),
        ];

        if ($language !== null) {
            $sql .= ' AND a.language = ?';
            $parameters[] = $language;
        }

        return (int) $entityManager->getConnection()->executeStatement($sql, $parameters);
    }

    public function save(Notification $notification): void
    {
        $this->getEntityManager()->persist($notification);
        $this->getEntityManager()->flush();
    }
}
