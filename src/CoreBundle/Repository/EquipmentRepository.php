<?php

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Equipment;
use Runalyze\Bundle\CoreBundle\Model\Equipment\EquipmentStatistics;

/**
 * @extends ServiceEntityRepository<Equipment>
 */
class EquipmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Equipment::class);
    }

    /**
     * @return Equipment[]
     */
    public function findForTypeId(int $equipmentTypeId, Account $account): array
    {
        return $this->findBy([
            'type' => $equipmentTypeId,
            'account' => $account->getId(),
        ]);
    }

    /**
     * @return Equipment[]
     */
    public function findForPanel(int $equipmentTypeId, Account $account): array
    {
        return $this->createQueryBuilder('equipment')
            ->where('equipment.type = :typeId')
            ->andWhere('equipment.account = :account')
            ->setParameter('typeId', $equipmentTypeId)
            ->setParameter('account', $account->getId())
            ->orderBy('equipment.dateEnd', \SortDirection::Ascending)
            ->addOrderBy('equipment.distance', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param string|string[] $equipmentName
     * @return Equipment[]
     */
    public function findForName(string|array $equipmentName, Account $account): array
    {
        return $this->findBy([
            'account' => $account->getId(),
            'name' => $equipmentName,
        ]);
    }

    public function getStatisticsForType(int $typeId, Account $account): EquipmentStatistics
    {
        return new EquipmentStatistics(
            $this->createQueryBuilder('eq')
                ->select('eq')
                ->addSelect('SUM(1) as num')
                ->addSelect('MIN(t.s/t.distance) as max_pace')
                ->addSelect('MAX(t.distance) as max_distance')
                ->join('eq.activity', 't')
                ->where('eq.type = :typeid')
                ->andWhere('eq.account = :account')
                ->andWhere('t.account = :account')
                ->setParameter(':typeid', $typeId)
                ->setParameter(':account', $account->getId())
                ->addOrderBy('eq.distance', \SortDirection::Descending)
                ->groupBy('eq.id')
                ->getQuery()
                ->getResult()
        );
    }

    /**
     * @param Equipment[] $equipment
     * @param ?int $additionalDuration [s]
     * @param ?float $additionalDistance [km]
     */
    public function updateEquipment(array $equipment, ?int $additionalDuration = null, ?float $additionalDistance = null, bool $flush = true): void
    {
        foreach ($equipment as $object) {
            $object->addTime($additionalDuration);
            $object->addDistance($additionalDistance);
            $this->getEntityManager()->persist($object);
        }

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function save(Equipment $equipment): void
    {
        $this->getEntityManager()->persist($equipment);
        $this->getEntityManager()->flush();
    }

    public function remove(Equipment $equipment): void
    {
        $this->getEntityManager()->remove($equipment);
        $this->getEntityManager()->flush();
    }
}
