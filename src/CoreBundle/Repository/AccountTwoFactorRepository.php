<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\AccountTwoFactor;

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
