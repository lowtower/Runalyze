<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Entity\Hrv;

/**
 * @extends ServiceEntityRepository<Hrv>
 */
class HrvRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Hrv::class);
    }

    public function findForActivity(int $activityId): ?Hrv
    {
        return $this->findOneBy([
            'activity' => $activityId,
        ]);
    }
}
