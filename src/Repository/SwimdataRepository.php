<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Swimdata;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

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
