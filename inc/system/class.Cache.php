<?php

declare(strict_types=1);

/**
 * Class: Cache - Wrapper for PHPFastCache
 * @author Michael Pohl
 * @package Runalyze\System
 */

use Phpfastcache\Core\Pool\ExtendedCacheItemPoolInterface;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;

class Cache
{
    /**
     * Absolute path for the cache directory
     */
    public const string PATH = LegacyCache::PATH;

    /**
     * @var string[]
     */
    private static array $ignoreKeywords = ['sport'];

    /**
     * Boolean flag: Cache enabled?
     */
    public bool $footer_sent = true;

    public static ExtendedCacheItemPoolInterface $cache;

    public function __construct()
    {
        if (isset(self::$cache)) {
            return;
        }

        self::$cache = LegacyCache::createPool(self::PATH);
    }

    private static function isDefaultScope(string $keyword, int $nousercache): bool
    {
        return $nousercache === 0 && ! in_array($keyword, self::$ignoreKeywords, true);
    }

    private static function resolveKey(string $keyword, int $nousercache): string
    {
        return LegacyCache::cacheKey(self::$cache, $keyword, self::isDefaultScope($keyword, $nousercache) ? SessionAccountHandler::getId() : false);
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function set(string $keyword, mixed $data, int|DateInterval|null $time, int $nousercache = 0): void
    {
        $key = self::resolveKey($keyword, $nousercache);

        $item = self::$cache->getItem($key);
        $item->set($data)
            ->expiresAfter($time);
        self::$cache->save($item);
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function get(string $keyword, int $nousercache = 0): mixed
    {
        $key = self::resolveKey($keyword, $nousercache);
        $item = self::$cache->getItem($key);

        if (! $item->isHit()) {
            return null;
        }

        return $item->get();
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function delete(string $keyword, int $nousercache = 0): bool
    {
        $key = self::resolveKey($keyword, $nousercache);

        return self::$cache->deleteItem($key);
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function clean(): void
    {
        $accountId = SessionAccountHandler::getId();

        if ($accountId === 0) {
            self::$cache->clear();
        } else {
            LegacyCache::invalidateAccount(self::$cache, $accountId);
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function is(string $keyword, int $nousercache = 0): bool
    {
        $key = self::resolveKey($keyword, $nousercache);

        return self::$cache->hasItem($key);
    }
}
