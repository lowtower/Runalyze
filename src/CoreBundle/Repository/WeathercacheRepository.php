<?php

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;
use Runalyze\Bundle\CoreBundle\Entity\Weathercache;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\DatabaseCacheInterface;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\DatabaseCache;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<WeatherCache>
 */
#[AsAlias(id: DatabaseCacheInterface::class)]
class WeathercacheRepository extends ServiceEntityRepository implements DatabaseCacheInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Weathercache::class);
    }

    /**
     * @param int $timeTolerance [s]
     */
    public function getCachedWeatherDataFor(Location $location, int $timeTolerance): ?WeatherData
    {
        $geohash = $location->getGeohash();
        $timestamp = $location->getTimestamp();

        if ($geohash !== null && $timestamp !== null) {
            $result = $this->createQueryBuilder('w')
                ->select('w')
                ->where('w.geohash LIKE :geohash')
                ->andWhere('w.time BETWEEN :starttime AND :endtime')
                ->setParameter('geohash', substr($geohash, 0, Weathercache::GEOHASH_PRECISION_LOOKUP) . '%')
                ->setParameter('starttime', $timestamp - $timeTolerance)
                ->setParameter('endtime', $timestamp + $timeTolerance)
                ->orderBy('w.time', \SortDirection::Descending)
                ->setMaxResults(1)
                ->getQuery()
                ->getOneOrNullResult();

            if ($result instanceof Weathercache) {
                return $result->getAsWeatherData();
            }
        }

        return null;
    }

    /**
     * The row is inserted without the entity manager, because it would be closed
     * if another process stores the weather of the same place and time meanwhile.
     */
    public function cacheWeatherData(WeatherData $data, Location $location): void
    {
        if (! $location->hasPosition() || ! $location->hasDateTime()
            || $this->getCachedWeatherDataFor($location, DatabaseCache::TIME_PRECISION) instanceof WeatherData) {
            return;
        }

        $cache = new Weathercache();
        $cache->setWeatherData($data);
        $cache->setLocation($location);

        $metadata = $this->getClassMetadata();
        $row = [];
        foreach ($metadata->getFieldNames() as $field) {
            $row[$metadata->getColumnName($field)] = $metadata->getFieldValue($cache, $field);
        }

        try {
            $this->getEntityManager()
                ->getConnection()
                ->insert($metadata->getTableName(), $row);
        } catch (UniqueConstraintViolationException) {
            return;
        }
    }

    public function save(Weathercache $cache): void
    {
        $this->getEntityManager()->persist($cache);
        $this->getEntityManager()->flush();
    }
}
