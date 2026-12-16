<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Entity\Swimdata;

/**
 * @extends ServiceEntityRepository<Swimdata>
 */
class SwimdataRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Swimdata::class);
    }

    public function findForActivity(int $activityId): ?Swimdata
    {
        return $this->findOneBy([
            'activity' => $activityId,
        ]);
    }
}
