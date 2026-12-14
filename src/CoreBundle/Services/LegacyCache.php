<?php

namespace Runalyze\Bundle\CoreBundle\Services;

use Phpfastcache\CacheManager;
use Phpfastcache\Config\ConfigurationOption;
use Phpfastcache\Core\Pool\ExtendedCacheItemPoolInterface;
use Runalyze\Bundle\CoreBundle\Entity\Hrv;
use Runalyze\Bundle\CoreBundle\Entity\Raceresult;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Swimdata;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class LegacyCache
{
    public const string PATH = __DIR__ . '/../../../var/cache/legacy';

    private readonly ExtendedCacheItemPoolInterface $cache;

    public function __construct(
        #[Autowire(param: 'app.legacy_cache_directory')]
        string $path
    ) {
        $this->cache = CacheManager::getInstance('files', new ConfigurationOption([
            'path' => $path,
        ]));
    }

    public static function cacheKey(string $keyword, int|bool $accountId = false): string
    {
        return $accountId === false
            ? 'v2.shared.' . $keyword
            : 'v2.account.' . (int) $accountId . '.' . $keyword;
    }

    public function delete(string $keyword, int|bool $accountId = false): bool
    {
        $key = self::cacheKey($keyword, $accountId);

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
