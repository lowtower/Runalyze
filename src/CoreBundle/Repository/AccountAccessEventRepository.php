<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\AccountAccessEvent;

/**
 * @extends ServiceEntityRepository<AccountAccessEvent>
 */
class AccountAccessEventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AccountAccessEvent::class);
    }

    /**
     * Only the ids of deleted accounts are kept.
     *
     * @return list<array{accountId: int, actorId: int, actorName: ?string, createdAt: int}>
     */
    public function findLatestDeletions(int $limit = 5): array
    {
        $rows = $this->createQueryBuilder('event')
            ->select('event.accountId', 'event.actorId', 'event.createdAt', 'actor.username AS actorName')
            ->leftJoin(Account::class, 'actor', Join::ON, 'actor.id = event.actorId')
            ->where('event.action = :action')
            ->setParameter('action', AccountAccessEvent::ACTION_DELETED)
            ->orderBy('event.createdAt', \SortDirection::Descending)
            ->addOrderBy('event.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(
            static fn (array $row): array => [
                'accountId' => (int) $row['accountId'],
                'actorId' => (int) $row['actorId'],
                'actorName' => $row['actorName'] === null ? null : (string) $row['actorName'],
                'createdAt' => (int) $row['createdAt'],
            ],
            $rows
        ));
    }

    /**
     * The actor name is null once the acting account has been deleted.
     *
     * @return list<array{action: string, actorId: int, actorName: ?string, createdAt: int}>
     */
    public function findLatestForAccount(int $accountId, int $limit = 20): array
    {
        $rows = $this->createQueryBuilder('event')
            ->select('event.action', 'event.actorId', 'event.createdAt', 'actor.username AS actorName')
            ->leftJoin(Account::class, 'actor', Join::ON, 'actor.id = event.actorId')
            ->where('event.accountId = :accountId')
            ->setParameter('accountId', $accountId)
            ->orderBy('event.createdAt', \SortDirection::Descending)
            ->addOrderBy('event.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(
            static fn (array $row): array => [
                'action' => (string) $row['action'],
                'actorId' => (int) $row['actorId'],
                'actorName' => $row['actorName'] === null ? null : (string) $row['actorName'],
                'createdAt' => (int) $row['createdAt'],
            ],
            $rows
        ));
    }
}
