<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Hrv;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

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
