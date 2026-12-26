<?php

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\AccountAccessEvent;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<Account>
 */
class AccountRepository extends ServiceEntityRepository implements UserLoaderInterface, PasswordUpgraderInterface
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly ClockInterface $clock
    ) {
        parent::__construct($registry, Account::class);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (! $user instanceof Account) {
            return;
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }

    /**
     * @return list<array{id: int, username: string, role: ?UserRole, registerdate: ?int, lastaction: ?int, suspended: bool, activated: bool}>
     */
    public function findAdministrationRows(string $search, ?UserRole $role, string $status, int $offset, int $limit): array
    {
        $query = $this->administrationQuery()
            ->orderBy('u.username', \SortDirection::Ascending)
            ->addOrderBy('u.id', \SortDirection::Ascending)
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($search !== '') {
            $search = strtr(mb_strtolower($search), [
                '!' => '!!',
                '%' => '!%',
                '_' => '!_',
            ]);
            $query->andWhere("(LOWER(u.username) LIKE :search ESCAPE '!' OR LOWER(u.mail) LIKE :search ESCAPE '!')")
                ->setParameter('search', '%' . $search . '%');
        }

        if ($role instanceof UserRole) {
            $query->andWhere('u.role = :role')->setParameter('role', $role->value);
        }

        if ($status === 'active') {
            $query->andWhere("(u.activationHash IS NULL OR u.activationHash = '')")
                ->andWhere('u.suspended = 0');
        } elseif ($status === 'pending') {
            $query->andWhere("u.activationHash IS NOT NULL AND u.activationHash <> ''");
        } elseif ($status === 'suspended') {
            $query->andWhere("(u.activationHash IS NULL OR u.activationHash = '')")
                ->andWhere('u.suspended = 1');
        }

        return array_values(array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'username' => (string) $row['username'],
                'role' => UserRole::tryFrom((int) $row['role']),
                'registerdate' => $row['registerdate'] === null ? null : (int) $row['registerdate'],
                'lastaction' => $row['lastaction'] === null ? null : (int) $row['lastaction'],
                'suspended' => (bool) $row['suspended'],
                'activated' => (bool) $row['activated'],
            ],
            $query->getQuery()->getArrayResult()
        ));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAdministrationDetails(int $id): ?array
    {
        $details = $this->administrationQuery()
            ->addSelect('u.mail', 'u.allowSupport')
            ->where('u.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult(AbstractQuery::HYDRATE_ARRAY);

        if ($details === null) {
            return null;
        }

        return [
            ...$details,
            'role' => UserRole::tryFrom((int) $details['role']),
        ];
    }

    /**
     * Pending and suspended accounts are counted like in the filter of the account list.
     * The last action is initially the registration, so accounts pending activation do not count as active.
     *
     * @return array{total: int, recentlyActive: int, recentlyRegistered: int, pending: int, suspended: int}
     */
    public function countForAdministration(int $activeSince, int $registeredSince): array
    {
        $activated = "(u.activationHash IS NULL OR u.activationHash = '')";
        $row = $this->createQueryBuilder('u')
            ->select('COUNT(u.id) AS total')
            ->addSelect('SUM(CASE WHEN ' . $activated . ' AND u.lastaction >= :activeSince THEN 1 ELSE 0 END) AS recentlyActive')
            ->addSelect('SUM(CASE WHEN u.registerdate >= :registeredSince THEN 1 ELSE 0 END) AS recentlyRegistered')
            ->addSelect('SUM(CASE WHEN ' . $activated . ' THEN 0 ELSE 1 END) AS pending')
            ->addSelect('SUM(CASE WHEN ' . $activated . ' AND u.suspended = 1 THEN 1 ELSE 0 END) AS suspended')
            ->setParameter('activeSince', $activeSince)
            ->setParameter('registeredSince', $registeredSince)
            ->getQuery()
            ->getSingleResult(AbstractQuery::HYDRATE_ARRAY);

        return [
            'total' => (int) $row['total'],
            'recentlyActive' => (int) $row['recentlyActive'],
            'recentlyRegistered' => (int) $row['recentlyRegistered'],
            'pending' => (int) $row['pending'],
            'suspended' => (int) $row['suspended'],
        ];
    }

    private function administrationQuery(): QueryBuilder
    {
        return $this->createQueryBuilder('u')
            ->select('u.id', 'u.username', 'u.role', 'u.registerdate', 'u.lastaction', 'u.suspended')
            ->addSelect("CASE WHEN (u.activationHash IS NULL OR u.activationHash = '') THEN 1 ELSE 0 END AS activated");
    }

    public function findForUsername(string $username): ?Account
    {
        return $this->createQueryBuilder('u')
            ->where('u.username = :username')
            ->setParameter('username', $username)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param string|string[] $language language key(s)
     * @param bool $excluded if set, all but given languages will be selected
     * @return list<int|numeric-string> account ids
     */
    public function findAllByLanguage(string|array $language, bool $excluded = false): array
    {
        return $this->findAllByLanguageQueryBuilder($language, $excluded)
            ->getQuery()
            ->getResult('COLUMN_HYDRATOR');
    }

    /**
     * @param string|string[] $language language key(s)
     * @param bool $excluded if set, all but given languages will be selected
     */
    public function findAllByLanguageQueryBuilder(string|array $language, bool $excluded = false): QueryBuilder
    {
        if (! is_array($language)) {
            $language = [$language];
        }

        $queryBuilder = $this->createQueryBuilder('u')
            ->select('u.id');

        if ($language !== []) {
            $queryBuilder
                ->where('u.language ' . ($excluded ? 'NOT' : '') . ' IN (:lang)')
                ->setParameter('lang', $language, \Doctrine\DBAL\ArrayParameterType::STRING);
        }

        return $queryBuilder;
    }

    /**
     * #TSC: because of the UserLoaderInterface and the configuration in security.yml/provider this method is call while authentication.
     *
     * @param string $username username or mail
     */
    public function loadUserByUsername(string $username): ?Account
    {
        return $this->loadUserByIdentifier($username);
    }

    /**
     * @param string $identifier username or mail
     */
    public function loadUserByIdentifier(string $identifier): ?Account
    {
        return $this->createQueryBuilder('u')
            ->where('u.username = :username OR u.mail = :mail')
            ->setParameter('username', $identifier)
            ->setParameter('mail', $identifier)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function getAmountOfActivatedUsers(bool $cache = true): int
    {
        $query = $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->where('u.activationHash is NULL')
            ->getQuery();

        if ($cache) {
            $query->enableResultCache(320);
        } else {
            $query->disableResultCache();
        }

        return (int) $query->getSingleScalarResult();
    }

    /**
     * The period starts again when an administrator resends the activation mail.
     *
     * @return list<int|numeric-string> Deleted account IDs.
     */
    public function deleteNotActivatedAccounts(int $days = 7): array
    {
        $minimumAge = $this->clock->now()->getTimestamp() - $days * 86400;
        // An empty hash belongs to an activated account. The subquery must not refer to the account, because
        // a DELETE statement has no alias and its "id" would be the one of the event.
        $expired = "u.activationHash IS NOT NULL AND u.activationHash <> '' AND u.registerdate < :minimumAge"
            . ' AND u.id NOT IN (SELECT e.accountId FROM ' . AccountAccessEvent::class . ' e'
            . ' WHERE e.action = :resent AND e.createdAt >= :minimumAge)';

        $deletedAccounts = $this->createQueryBuilder('u')
            ->select('u.id')
            ->where($expired)
            ->setParameter('minimumAge', $minimumAge)
            ->setParameter('resent', AccountAccessEvent::ACTION_ACTIVATION_RESENT)
            ->getQuery()
            ->getResult('COLUMN_HYDRATOR');

        $this->createQueryBuilder('u')
            ->delete()
            ->where($expired)
            ->setParameter('minimumAge', $minimumAge)
            ->setParameter('resent', AccountAccessEvent::ACTION_ACTIVATION_RESENT)
            ->getQuery()
            ->execute();

        return $deletedAccounts;
    }

    /**
     * @param array<string, mixed> $criteria
     */
    public function existsOneWith(array $criteria): bool
    {
        return $this->findOneBy($criteria) !== null;
    }

    /**
     * @return bool true on success
     */
    public function deleteByHash(string $deletionHash): bool
    {
        $account = $this->findOneBy([
            'deletionHash' => $deletionHash,
        ]);

        if ($account !== null) {
            $this->getEntityManager()->remove($account);
            $this->getEntityManager()->flush();

            return true;
        }

        return false;
    }

    /**
     * @return bool true on success
     */
    public function activateByHash(string $activationHash): bool
    {
        $account = $this->findOneBy([
            'activationHash' => $activationHash,
        ]);

        if ($account !== null) {
            $this->save($account->removeActivationHash());

            return true;
        }

        return false;
    }

    public function save(Account $account): void
    {
        $this->getEntityManager()->persist($account);
        $this->getEntityManager()->flush();
    }
}
