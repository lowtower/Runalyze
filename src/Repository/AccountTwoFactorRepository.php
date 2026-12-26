<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Account;
use App\Entity\AccountTwoFactor;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AccountTwoFactor>
 */
class AccountTwoFactorRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AccountTwoFactor::class);
    }

    public function findForAccount(Account $account): ?AccountTwoFactor
    {
        return $this->find($account->requireId());
    }

    /**
     * Must be called within a transaction.
     */
    public function findForAccountWithLock(Account $account): ?AccountTwoFactor
    {
        return $this->find($account->requireId(), LockMode::PESSIMISTIC_WRITE);
    }
}
