<?php

namespace Runalyze\Bundle\CoreBundle\Services;

use DateInterval;
use Phpfastcache\CacheManager;
use Phpfastcache\Config\ConfigurationOption;
use Phpfastcache\Core\Item\ExtendedCacheItemInterface;
use Phpfastcache\Core\Pool\ExtendedCacheItemPoolInterface;
use Runalyze\Bundle\CoreBundle\Entity\Hrv;
use Runalyze\Bundle\CoreBundle\Entity\Raceresult;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Swimdata;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class LegacyCache
{
    public const string PATH = __DIR__ . '/../../../var/cache/legacy';

    private readonly ExtendedCacheItemPoolInterface $cache;

    public function __construct(
        #[Autowire(param: 'app.legacy_cache_directory')]
        string $path
    ) {
        $this->cache = self::createPool($path);
    }

    public static function createPool(string $path): ExtendedCacheItemPoolInterface
    {
        return CacheManager::getInstance('files', new ConfigurationOption([
            'path' => $path,
            'useStaticItemCaching' => false,
        ]));
    }

    public static function cacheKey(ExtendedCacheItemPoolInterface $pool, string $keyword, int|bool $accountId = false): string
    {
        if ($accountId === false) {
            return 'v2.shared.' . $keyword;
        }

        $accountId = (int) $accountId;
        $item = $pool->getItem(self::generationKey($accountId));
        $generation = $item->isHit() ? $item->get() : null;

        if (! is_string($generation) || strlen($generation) !== 32 || ! ctype_xdigit($generation)) {
            $generation = self::replaceGeneration($pool, $item);
        }

        return 'v3.account.' . $accountId . '.' . $generation . '.' . $keyword;
    }

    private static function generationKey(int $accountId): string
    {
        return 'v3.generation.' . $accountId;
    }

    /**
     * @throws RuntimeException if the new generation cannot be persisted
     */
    private static function replaceGeneration(ExtendedCacheItemPoolInterface $pool, ExtendedCacheItemInterface $item): string
    {
        $generation = bin2hex(random_bytes(16));
        $item->set($generation)
            ->expiresAfter(150 * 86400);

        if (! $pool->save($item)) {
            throw new RuntimeException('Cannot persist the legacy cache generation.');
        }

        return $generation;
    }

    public static function invalidateAccount(ExtendedCacheItemPoolInterface $pool, int $accountId): void
    {
        self::replaceGeneration($pool, $pool->getItem(self::generationKey($accountId)));
    }

    public function clearAccount(int $accountId): void
    {
        self::invalidateAccount($this->cache, $accountId);
    }

    public function get(string $keyword, int|bool $accountId = false): mixed
    {
        $item = $this->cache->getItem(self::cacheKey($this->cache, $keyword, $accountId));

        return $item->isHit() ? $item->get() : null;
    }

    public function set(string $keyword, mixed $data, int|DateInterval $time, int|bool $accountId = false): void
    {
        $item = $this->cache->getItem(self::cacheKey($this->cache, $keyword, $accountId));
        $item->set($data)
            ->expiresAfter($time);

        $this->cache->save($item);
    }

    public function delete(string $keyword, int|bool $accountId = false): bool
    {
        $key = self::cacheKey($this->cache, $keyword, $accountId);

        if (! $this->cache->hasItem($key)) {
            return false;
        }

        return $this->cache->deleteItem($key);
    }

    public function clearActivityCache(Training $activity): void
    {
        $accountId = $activity->getAccount()
            ->getId();

        if ($activity->getRoute() instanceof Route) {
            $this->delete('route' . $activity->getRoute()->getId(), $accountId);
        }

        if ($activity->getTrackdata() instanceof Trackdata) {
            $this->delete('trackdata' . $activity->getId(), $accountId);
        }

        if ($activity->getSwimdata() instanceof Swimdata) {
            $this->delete('swimdata' . $activity->getId(), $accountId);
        }

        if ($activity->getHrv() instanceof Hrv) {
            $this->delete('hrv' . $activity->getId(), $accountId);
        }

        if ($activity->getRaceresult() instanceof Raceresult) {
            $this->delete('raceresult' . $activity->getId(), $accountId);
        }

        $this->delete('training' . $activity->getId(), $accountId);
    }

    public function clearRaceResultCache(Raceresult $raceResult): void
    {
        $accountId = $raceResult->getAccount()
            ->getId();

        $this->delete('raceresult' . $raceResult->getActivity()->getId(), $accountId);
    }
}
