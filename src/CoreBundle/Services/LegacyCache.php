<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use DateInterval;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Runalyze\Bundle\CoreBundle\Entity\Hrv;
use Runalyze\Bundle\CoreBundle\Entity\Raceresult;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Swimdata;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use RuntimeException;

class LegacyCache
{
    public function __construct(
        private readonly CacheItemPoolInterface $cache
    ) {}

    private function cacheKey(string $keyword, int|bool $accountId): string
    {
        if ($accountId === false) {
            return hash('sha256', 'v2.shared.' . $keyword);
        }

        $accountId = (int) $accountId;
        $item = $this->cache->getItem(self::generationKey($accountId));
        $generation = $item->isHit() ? $item->get() : null;

        if (! is_string($generation) || strlen($generation) !== 32 || ! ctype_xdigit($generation)) {
            $generation = $this->replaceGeneration($item);
        }

        return hash('sha256', 'v3.account.' . $accountId . '.' . $generation . '.' . $keyword);
    }

    private static function generationKey(int $accountId): string
    {
        return 'v3.generation.' . $accountId;
    }

    /**
     * @throws RuntimeException if the new generation cannot be persisted
     */
    private function replaceGeneration(CacheItemInterface $item): string
    {
        $generation = bin2hex(random_bytes(16));
        $item->set($generation)
            ->expiresAfter(150 * 86400);

        if (! $this->cache->save($item)) {
            throw new RuntimeException('Cannot persist the legacy cache generation.');
        }

        return $generation;
    }

    public function clearAccount(int $accountId): void
    {
        $this->replaceGeneration($this->cache->getItem(self::generationKey($accountId)));
    }

    public function get(string $keyword, int|bool $accountId = false): mixed
    {
        $item = $this->cache->getItem($this->cacheKey($keyword, $accountId));

        return $item->isHit() ? $item->get() : null;
    }

    public function set(string $keyword, mixed $data, int|DateInterval $time, int|bool $accountId = false): void
    {
        $item = $this->cache->getItem($this->cacheKey($keyword, $accountId));
        $item->set($data)
            ->expiresAfter($time);

        $this->cache->save($item);
    }

    public function delete(string $keyword, int|bool $accountId = false): bool
    {
        $key = $this->cacheKey($keyword, $accountId);

        if (! $this->cache->hasItem($key)) {
            return false;
        }

        return $this->cache->deleteItem($key);
    }

    public function clearActivityCache(Training $activity): void
    {
        $accountId = $activity->getAccount()
            ->getId();

        if ($accountId === null) {
            return;
        }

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
        $accountId = $raceResult->getAccount()?->getId();
        $activityId = $raceResult->getActivity()?->getId();

        if ($accountId === null || $activityId === null) {
            return;
        }

        $this->delete('raceresult' . $activityId, $accountId);
    }
}
