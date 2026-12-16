<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;

/**
 * @extends ServiceEntityRepository<Trackdata>
 */
class TrackdataRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Trackdata::class);
    }

    public function findForActivity(int $activityId, Account $account): ?Trackdata
    {
        return $this->findOneBy([
            'activity' => $activityId,
            'account' => $account,
        ]);
    }

    public function save(Trackdata $trackdata): void
    {
        $this->getEntityManager()->persist($trackdata);
        $this->getEntityManager()->flush();
    }
}
