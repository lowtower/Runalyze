<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Dataset;

/**
 * @extends ServiceEntityRepository<Dataset>
 */
class DatasetRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Dataset::class);
    }

    /**
     * @return Dataset[]
     */
    public function findAllFor(Account $account): array
    {
        return $this->findBy(
            [
                'account' => $account->getId(),
            ],
            [
                'position' => 'ASC',
            ]
        );
    }

    public function save(Dataset $dataset): void
    {
        $this->getEntityManager()->persist($dataset);
        $this->getEntityManager()->flush();
    }

    public function remove(Dataset $dataset): void
    {
        $this->getEntityManager()->remove($dataset);
        $this->getEntityManager()->flush();
    }
}
