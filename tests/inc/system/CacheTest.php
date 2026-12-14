<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\System;

use Cache;
use DateInterval;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use SessionAccountHandler;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class CacheTest extends TestCase
{
    public function testCachePathResolvesToTheLegacyCacheDirectory(): void
    {
        $this->assertDirectoryExists(Cache::PATH);
        $this->assertSame(realpath(FRONTEND_PATH . '../var/cache/legacy'), realpath(Cache::PATH));
        $this->assertSame(LegacyCache::PATH, Cache::PATH);
    }

    public function testModernCacheDeletesItemsFromTheSamePoolAsLegacyCache(): void
    {
        new Cache();
        $modernCache = new LegacyCache(LegacyCache::PATH);
        $property = new ReflectionProperty(LegacyCache::class, 'cache');

        $this->assertSame(Cache::$cache, $property->getValue($modernCache));

        $keyword = uniqid('cache_test_shared_pool_', true);

        try {
            Cache::set($keyword, 'cached-value', 3600);

            $this->assertSame('cached-value', Cache::get($keyword));
            $this->assertTrue($modernCache->delete($keyword, SessionAccountHandler::getId()));
            $this->assertNull(Cache::get($keyword));
            $this->assertFalse(Cache::is($keyword));
        } finally {
            Cache::delete($keyword);
        }
    }

    public function testConstructingCacheRepeatedlyInTheSameProcessDoesNotEmitANotice(): void
    {
        new Cache();
        new Cache();

        $this->assertDirectoryExists(Cache::PATH);
        $this->assertDirectoryIsWritable(Cache::PATH);
    }

    public function testGetReturnsNullForKeywordThatWasNeverSet(): void
    {
        $this->assertNull(Cache::get(uniqid('cache_test_missing_', true)));
    }

    public function testSetAndGetRoundTripForUserScopedKeyword(): void
    {
        $keyword = uniqid('cache_test_scoped_', true);

        Cache::set($keyword, 'value-1', 3600);

        $this->assertSame('value-1', Cache::get($keyword));

        Cache::delete($keyword);
    }

    public function testSetAcceptsDateIntervalAsExpirationTime(): void
    {
        $keyword = uniqid('cache_test_interval_', true);

        Cache::set($keyword, 'value-2', new DateInterval('PT1H'));

        $this->assertSame('value-2', Cache::get($keyword));

        Cache::delete($keyword);
    }

    public function testIsReturnsFalseBeforeAndTrueAfterSettingAKeyword(): void
    {
        $keyword = uniqid('cache_test_is_', true);

        $this->assertFalse(Cache::is($keyword));

        Cache::set($keyword, 'value-3', 3600);

        $this->assertTrue(Cache::is($keyword));

        Cache::delete($keyword);
    }

    public function testDeleteRemovesAPreviouslySetKeyword(): void
    {
        $keyword = uniqid('cache_test_delete_', true);

        Cache::set($keyword, 'value-4', 3600);

        $this->assertTrue(Cache::delete($keyword));
        $this->assertFalse(Cache::is($keyword));
        $this->assertNull(Cache::get($keyword));
    }

    public function testSharedAndAccountScopedValuesWithTheSameKeywordAreIndependent(): void
    {
        $keyword = uniqid('cache_test_namespace_', true);

        try {
            Cache::set($keyword, 'account-value', 3600);
            Cache::set($keyword, 'shared-value', 3600, 1);

            $this->assertSame('account-value', Cache::get($keyword));
            $this->assertSame('shared-value', Cache::get($keyword, 1));
            $this->assertTrue(Cache::delete($keyword, 1));
            $this->assertSame('account-value', Cache::get($keyword));
        } finally {
            Cache::delete($keyword);
            Cache::delete($keyword, 1);
        }
    }

    public function testNousercacheFlagStoresKeywordInSharedNamespace(): void
    {
        $keyword = uniqid('cache_test_nouser_', true);

        Cache::set($keyword, 'shared-value', 3600, 1);

        $this->assertSame('shared-value', Cache::get($keyword, 1));
        $this->assertNull(Cache::get($keyword));

        Cache::delete($keyword, 1);
    }

    public function testSetGetAndDeleteAreConsistentForIgnoredKeywordsWithDefaultNousercacheFlag(): void
    {
        Cache::set('sport', 'marathon', 3600);

        $this->assertTrue(Cache::is('sport'));
        $this->assertSame('marathon', Cache::get('sport'));
        $this->assertTrue(Cache::delete('sport'));
        $this->assertFalse(Cache::is('sport'));
        $this->assertNull(Cache::get('sport'));
    }

    public function testIgnoredKeywordIsStoredUnscopedRegardlessOfTheNousercacheFlag(): void
    {
        Cache::set('sport', 'marathon', 3600, 1);

        $this->assertSame(
            'marathon',
            Cache::get('sport'),
            'Ignored keywords must always be stored unscoped, whether nousercache is passed as 0 or 1.'
        );

        Cache::delete('sport');
    }

    public function testCleanInvalidatesOnlyTheCurrentAccountAndAllowsNewEntries(): void
    {
        $keyword = uniqid('cache_test_generation_', true);
        $accountId = 91234567;
        $otherAccountId = 91234568;
        $modernCache = new LegacyCache(LegacyCache::PATH);

        Cache::set($keyword, 'shared-value', 3600, 1);

        try {
            SessionAccountHandler::withAccountIdResolver(static fn (): int => $otherAccountId, static function () use ($keyword): void {
                Cache::set($keyword, 'other-value', 3600);
            });

            SessionAccountHandler::withAccountIdResolver(static fn (): int => $accountId, function () use ($keyword, $modernCache, $accountId): void {
                Cache::set($keyword, 'old-value', 3600);

                $this->assertTrue(Cache::is($keyword));
                Cache::clean();

                $this->assertNull(Cache::get($keyword));
                $this->assertFalse(Cache::is($keyword));
                $this->assertFalse($modernCache->delete($keyword, $accountId));

                Cache::set($keyword, 'new-value', 3600);
                $this->assertSame('new-value', Cache::get($keyword));

                $modernCache->clearAccount($accountId);
                $this->assertNull(Cache::get($keyword));
            });

            SessionAccountHandler::withAccountIdResolver(static fn (): int => $otherAccountId, function () use ($keyword): void {
                $this->assertSame('other-value', Cache::get($keyword));
            });
            $this->assertSame('shared-value', Cache::get($keyword, 1));
        } finally {
            $modernCache->delete($keyword, $accountId);
            $modernCache->delete($keyword, $otherAccountId);
            Cache::delete($keyword, 1);
        }
    }
}
