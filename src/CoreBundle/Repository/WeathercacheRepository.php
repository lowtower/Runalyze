<?php

namespace Runalyze\Bundle\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Runalyze\Bundle\CoreBundle\Entity\Weathercache;
use Runalyze\Parser\Activity\Common\Data\WeatherData;
use Runalyze\Service\WeatherForecast\DatabaseCacheInterface;
use Runalyze\Service\WeatherForecast\Location;
use Runalyze\Service\WeatherForecast\Strategy\DatabaseCache;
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

    public function cacheWeatherData(WeatherData $data, Location $location): void
    {
        if (! $this->getCachedWeatherDataFor($location, DatabaseCache::TIME_PRECISION) instanceof \Runalyze\Parser\Activity\Common\Data\WeatherData) {
            $cache = new Weathercache();
            $cache->setWeatherData($data);
            $cache->setLocation($location);

            $this->save($cache);
        }
    }

    public function save(Weathercache $cache): void
    {
        $this->getEntityManager()->persist($cache);
        $this->getEntityManager()->flush();
    }
}
