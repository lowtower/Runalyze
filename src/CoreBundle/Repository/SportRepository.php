<?php

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Sport\Profile\SportProfileFactory;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Model\Sport\SportStatistics;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends ServiceEntityRepository<Sport>
 */
class SportRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($registry, Sport::class);
    }

    /**
     * @return Sport[]
     */
    public function findAllFor(Account $account): array
    {
        return $this->findBy([
            'account' => $account->getId(),
        ]);
    }

    public function findInternalIdFor(InternalSport $internalSport, Account $account): ?Sport
    {
        return $this->findOneBy([
            'account' => $account->getId(),
            'internalSportId' => $internalSport->value,
        ]);
    }

    public function findRunningFor(Account $account, bool $returnNull = false): ?Sport
    {
        $sport = $this->findInternalIdFor(InternalSport::Running, $account);

        if (! $sport instanceof Sport && ! $returnNull) {
            $sport = new Sport();
            $profile = SportProfileFactory::get(InternalSport::Running);
            $sport->setDataFrom($profile, $profile->getName($this->translator));
        }

        return $sport;
    }

    /**
     * @return Sport[]
     */
    public function findWithDistancesFor(Account $account): array
    {
        return $this->findBy([
            'account' => $account->getId(),
            'distances' => true,
        ]);
    }

    public function findThisOrAny(int $sportId, Account $account): ?Sport
    {
        /** @var null|Sport $requestedSport */
        $requestedSport = $this->find($sportId);

        if ($requestedSport !== null && $requestedSport->getAccount()->getId() != $account->getId()) {
            $requestedSport = null;
        }

        if ($requestedSport === null) {
            $results = $this->findBy(
                [
                    'account' => $account->getId(),
                ],
                null,
                1
            );

            if (count($results) === 1) {
                return $results[0];
            }
        }

        return $requestedSport;
    }

    /**
     * @param array<int|numeric-string> $sportIds
     */
    public function findEquipmentCategoryIdsFor(array $sportIds): mixed
    {
        // TODO: this query results in two joins with one of them being useless
        // SELECT r0_.id AS id_0, r1_.id AS id_1 FROM runalyze_sport r0_ INNER JOIN runalyze_equipment_sport r2_ ON r0_.id = r2_.sportid INNER JOIN runalyze_equipment_type r1_ ON r1_.id = r2_.equipment_typeid WHERE r0_.id IN (?)

        return $this->createQueryBuilder('s')
            ->innerJoin('s.equipmentType', 'e')
            ->select('s.id as sport_id, e.id as equipment_type_id')
            ->where('s.id IN(:sports)')
            ->setParameter('sports', $sportIds)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<int|numeric-string> internal sport ids
     */
    public function getUsedInternalSportIdsFor(Account $account): array
    {
        $queryBuilder = $this->createQueryBuilder('s');
        $queryBuilder
            ->select('s.internalSportId')
            ->where('s.account = :account')
            ->andWhere($queryBuilder->expr()->isNotNull('s.internalSportId'))
            ->setParameter('account', $account->getId());

        return $queryBuilder->getQuery()
            ->getResult('COLUMN_HYDRATOR');
    }

    public function isInternalTypeFree(InternalSport $internalSport, Account $account): bool
    {
        return ! $this->findInternalIdFor($internalSport, $account) instanceof Sport;
    }

    /**
     * @return array<int, string>
     */
    public function getFreeInternalTypes(Account $account): array
    {
        $allTypes = array_flip(SportProfileFactory::getChoices($this->translator));

        foreach ($this->getUsedInternalSportIdsFor($account) as $usedId) {
            if (isset($allTypes[$usedId])) {
                unset($allTypes[$usedId]);
            }
        }

        if (isset($allTypes[InternalSport::Generic->value])) {
            unset($allTypes[InternalSport::Generic->value]);
        }

        return $allTypes;
    }

    public function getSportStatisticsSince(?int $timestamp, Account $account): SportStatistics
    {
        return new SportStatistics(new LocalTime($timestamp)->toServerTime(), $this->findSportTotalsSince($timestamp, $account));
    }

    /**
     * @return list<array{0: Sport, num: int|numeric-string, count_distance: int|numeric-string|null, distance: float|int|numeric-string|null, time_in_s: float|int|numeric-string|null}>
     */
    public function findSportTotalsSince(?int $timestamp, Account $account): array
    {
        $queryBuilder = $this->getEntityManager()->createQueryBuilder()
            ->select('s')
            ->addSelect('COUNT(t.id) as num')
            ->addSelect('SUM(t.distance) as distance')
            ->addSelect('SUM(t.s) as time_in_s')
            ->addSelect('SUM(CASE WHEN t.distance > 0 THEN 1 ELSE 0 END) as count_distance')
            ->from(Sport::class, 's')
            ->innerJoin('s.trainings', 't', 'WITH', 't.account = :account')
            ->where('s.account = :account')
            ->setParameter(':account', $account->getId())
            ->groupBy('s.id')
            ->orderBy('distance', \SortDirection::Descending)
            ->addOrderBy('time_in_s', \SortDirection::Descending);

        if ($timestamp !== null) {
            $queryBuilder->andWhere('t.time >= :startTime');
            $queryBuilder->setParameter(':startTime', $timestamp);
        }

        return $queryBuilder->getQuery()->getResult();
    }

    public function save(Sport $sport): void
    {
        $this->getEntityManager()->persist($sport);
        $this->getEntityManager()->flush();
    }

    /**
     * The activity types of the sport are removed as well, since they cannot exist without it.
     */
    public function remove(Sport $sport): void
    {
        foreach ($sport->getTypes() as $type) {
            $this->getEntityManager()->remove($type);
        }

        $this->getEntityManager()->remove($sport);
        $this->getEntityManager()->flush();
    }
}
