<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Account;
use App\Entity\AccountApiToken;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AccountApiToken>
 */
class AccountApiTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AccountApiToken::class);
    }

    /**
     * @return list<AccountApiToken>
     */
    public function findAllForAccount(Account $account): array
    {
        return $this->findBy([
            'account' => $account,
        ], [
            'id' => 'ASC',
        ]);
    }

    public function findOneForAccount(Account $account, int $id): ?AccountApiToken
    {
        return $this->findOneBy([
            'account' => $account,
            'id' => $id,
        ]);
    }

    public function findOneByHash(Account $account, string $hash): ?AccountApiToken
    {
        return $this->findOneBy([
            'account' => $account,
            'hash' => $hash,
        ]);
    }
}
