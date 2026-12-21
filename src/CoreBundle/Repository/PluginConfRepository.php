<?php

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\PluginConf;

/**
 * @extends ServiceEntityRepository<PluginConf>
 */
class PluginConfRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PluginConf::class);
    }

    /**
     * @param int[] $pluginIds
     * @return array<int, array<string, string>>
     */
    public function findValuesForPlugins(array $pluginIds): array
    {
        if ($pluginIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('configuration')
            ->select('IDENTITY(configuration.plugin) AS pluginId', 'configuration.config', 'configuration.value')
            ->where('IDENTITY(configuration.plugin) IN (:pluginIds)')
            ->setParameter('pluginIds', $pluginIds)
            ->getQuery()
            ->getArrayResult();

        $values = [];
        foreach ($rows as $row) {
            $values[(int) $row['pluginId']][$row['config']] = $row['value'];
        }

        return $values;
    }

    /**
     * @throws NonUniqueResultException
     */
    public function findForPluginAndKey(int $pluginId, string $key): ?PluginConf
    {
        /** @var PluginConf|null $configuration */
        $configuration = $this->createQueryBuilder('configuration')
            ->where('IDENTITY(configuration.plugin) = :pluginId')
            ->andWhere('configuration.config = :key')
            ->setParameter('pluginId', $pluginId)
            ->setParameter('key', $key)
            ->getQuery()
            ->getOneOrNullResult();

        return $configuration;
    }

    public function save(PluginConf $configuration): void
    {
        $this->getEntityManager()->persist($configuration);
        $this->getEntityManager()->flush();
    }

    /**
     * @return list<int>
     */
    public function getAllActivityIdsOfFunRaces(Account $account): array
    {
        try {
            $result = $this->createQueryBuilder('c')
                ->innerJoin('c.plugin', 'p')
                ->select('c.value')
                ->where('p.account = :account')
                ->andWhere('p.key = :plugin')
                ->andWhere('c.config = :config')
                ->setParameter('account', $account)
                ->setParameter('plugin', 'RunalyzePluginStat_Wettkampf')
                ->setParameter('config', 'fun_ids')
                ->getQuery()
                ->getSingleScalarResult();
        } catch (NoResultException|NonUniqueResultException) {
            return [];
        }

        return self::parseActivityIds((string) $result);
    }

    /**
     * @return list<int>
     */
    public static function parseActivityIds(string $value): array
    {
        $ids = array_map(static fn (string $id): int => (int) trim($id), explode(',', $value));

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
