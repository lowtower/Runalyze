<?php

namespace App\Repository;

use App\Component\Account\BodyValueSorting;
use App\Entity\Account;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * @return User[]
     */
    public function findAllFor(Account $account): array
    {
        return $this->findBy([
            'account' => $account->getId(),
        ], [
            'time' => 'DESC',
        ]);
    }

    /**
     * @return list<User>
     */
    public function findPageFor(Account $account, BodyValueSorting $sort, SortDirection $direction, int $offset, int $limit): array
    {
        return $this->findBy([
            'account' => $account,
        ], [
            $sort->value => $direction === SortDirection::Ascending ? 'ASC' : 'DESC',
        ] + [
            'time' => 'DESC',
            'id' => 'DESC',
        ], $limit, $offset);
    }

    /**
     * @return ?int [bpm]
     */
    public function getCurrentRestingHeartRate(Account $account): ?int
    {
        $result = $this->createQueryBuilder('u')
            ->select('u.pulseRest')
            ->setMaxResults(1)
            ->where('u.account = :accountid')
            ->andWhere('u.pulseRest > 0')
            ->setParameter('accountid', $account->getId())
            ->orderBy('u.time', \SortDirection::Descending)
            ->getQuery()
            ->getOneOrNullResult(AbstractQuery::HYDRATE_SCALAR);

        return $result ? (int) $result['pulseRest'] : null;
    }

    /**
     * @return ?int [bpm]
     */
    public function getCurrentMaximalHeartRate(Account $account): ?int
    {
        $result = $this->createQueryBuilder('u')
            ->select('u.pulseMax')
            ->setMaxResults(1)
            ->where('u.account = :accountid')
            ->andWhere('u.pulseMax > 0')
            ->setParameter('accountid', $account->getId())
            ->orderBy('u.time', \SortDirection::Descending)
            ->getQuery()
            ->getOneOrNullResult(AbstractQuery::HYDRATE_SCALAR);

        return $result ? (int) $result['pulseMax'] : null;
    }

    public function save(User $user, Account $account): void
    {
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    public function getLatestEntryFor(Account $account): ?User
    {
        return $this->createQueryBuilder('u')
            ->where('u.account = :account')
            ->setParameter('account', $account->getId())
            ->addOrderBy('u.time', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return float|null [kg] last known weight at the given time or else the first one after it
     */
    public function findWeightAt(Account $account, int $timestamp): ?float
    {
        return $this->findWeight($account, 'u.time <= :timestamp', $timestamp, \SortDirection::Descending)
            ?? $this->findWeight($account, 'u.time > :timestamp', $timestamp, \SortDirection::Ascending);
    }

    private function findWeight(Account $account, string $condition, int $timestamp, \SortDirection $direction): ?float
    {
        $result = $this->createQueryBuilder('u')
            ->select('u.weight')
            ->where('u.account = :account')
            ->andWhere('u.weight > 0')
            ->andWhere($condition)
            ->setParameter('account', $account)
            ->setParameter('timestamp', $timestamp)
            ->orderBy('u.time', $direction)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult(AbstractQuery::HYDRATE_SCALAR);

        return $result === null ? null : (float) $result['weight'];
    }

    /**
     * @return array<array{time: int, weight: ?float, pulseRest: ?int}>
     */
    public function findWeightHistoryFor(Account $account, int $limit): array
    {
        $rows = $this->createHistoryQueryBuilder(
            $account,
            'u.time AS time, u.weight AS weight, u.pulseRest AS pulseRest',
            $limit,
            null
        )->getQuery()->getArrayResult();

        return array_map(static fn (array $row): array => [
            'time' => (int) $row['time'],
            'weight' => $row['weight'] === null ? null : (float) $row['weight'],
            'pulseRest' => $row['pulseRest'] === null ? null : (int) $row['pulseRest'],
        ], $rows);
    }

    /**
     * @return array<array{time: int, weight: ?float, pulseRest: ?int}>
     */
    public function findWeightHistorySince(Account $account, int $timestamp): array
    {
        $rows = $this->createHistoryQueryBuilder(
            $account,
            'u.time AS time, u.weight AS weight, u.pulseRest AS pulseRest',
            null,
            $timestamp
        )->getQuery()->getArrayResult();

        return array_map(static fn (array $row): array => [
            'time' => (int) $row['time'],
            'weight' => $row['weight'] === null ? null : (float) $row['weight'],
            'pulseRest' => $row['pulseRest'] === null ? null : (int) $row['pulseRest'],
        ], $rows);
    }

    /**
     * @return array<array{time: int, fat: ?float, water: ?float, muscles: ?float}>
     */
    public function findBodyCompositionHistoryFor(Account $account, int $limit): array
    {
        $rows = $this->createHistoryQueryBuilder(
            $account,
            'u.time AS time, u.fat AS fat, u.water AS water, u.muscles AS muscles',
            $limit,
            null
        )->getQuery()->getArrayResult();

        return array_map(static fn (array $row): array => [
            'time' => (int) $row['time'],
            'fat' => $row['fat'] === null ? null : (float) $row['fat'],
            'water' => $row['water'] === null ? null : (float) $row['water'],
            'muscles' => $row['muscles'] === null ? null : (float) $row['muscles'],
        ], $rows);
    }

    /**
     * @return array<array{time: int, fat: ?float, water: ?float, muscles: ?float}>
     */
    public function findBodyCompositionHistorySince(Account $account, int $timestamp): array
    {
        $rows = $this->createHistoryQueryBuilder(
            $account,
            'u.time AS time, u.fat AS fat, u.water AS water, u.muscles AS muscles',
            null,
            $timestamp
        )->getQuery()->getArrayResult();

        return array_map(static fn (array $row): array => [
            'time' => (int) $row['time'],
            'fat' => $row['fat'] === null ? null : (float) $row['fat'],
            'water' => $row['water'] === null ? null : (float) $row['water'],
            'muscles' => $row['muscles'] === null ? null : (float) $row['muscles'],
        ], $rows);
    }

    private function createHistoryQueryBuilder(
        Account $account,
        string $select,
        ?int $limit,
        ?int $timestamp
    ): QueryBuilder {
        $queryBuilder = $this->createQueryBuilder('u')
            ->select($select)
            ->where('u.account = :account')
            ->setParameter('account', $account)
            ->orderBy('u.time', \SortDirection::Descending);

        if ($timestamp !== null) {
            return $queryBuilder
                ->andWhere('u.time > :timestamp')
                ->setParameter('timestamp', $timestamp);
        }

        return $queryBuilder->setMaxResults($limit);
    }

    public function remove(User $user): void
    {
        $this->getEntityManager()->remove($user);
        $this->getEntityManager()->flush();
    }
}
