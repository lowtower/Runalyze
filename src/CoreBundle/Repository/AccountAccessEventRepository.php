<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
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
     * @return list<AccountAccessEvent>
     */
    public function findLatestForAccount(int $accountId, int $limit = 20): array
    {
        return $this->createQueryBuilder('event')
            ->where('event.accountId = :accountId')
            ->setParameter('accountId', $accountId)
            ->orderBy('event.createdAt', \SortDirection::Descending)
            ->addOrderBy('event.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
