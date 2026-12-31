<?php

declare(strict_types=1);

namespace App\Tests\Services\Import;

use App\Entity\Account;
use App\Entity\Hrv;
use App\Entity\Raceresult;
use App\Entity\Route;
use App\Entity\Swimdata;
use App\Entity\Trackdata;
use App\Entity\Training;
use App\Services\Import\ActivityCache;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[Group('default')]
final class ActivityCacheTest extends TestCase
{
    private Account $owner;

    private ActivityCache $cache;

    protected function setUp(): void
    {
        $this->owner = $this->accountWithId(1);
        $this->cache = new ActivityCache(new ArrayAdapter());
    }

    private function accountWithId(int $id): Account
    {
        $account = new Account(1_700_000_000);
        new ReflectionProperty(Account::class, 'id')->setValue($account, $id);

        return $account;
    }

    public function testGetWithNullHashReturnsTheGivenMergeTargetUnchanged(): void
    {
        $activityToMerge = new Training()->setAccount($this->owner)->setDistance(5.0);

        $this->assertNull($this->cache->get($this->owner, null));
        $this->assertSame($activityToMerge, $this->cache->get($this->owner, null, $activityToMerge));
    }

    public function testGetWithEmptyStringHashReturnsTheGivenMergeTargetUnchanged(): void
    {
        $activityToMerge = new Training()->setAccount($this->owner)->setDistance(5.0);

        $this->assertNull($this->cache->get($this->owner, ''));
        $this->assertSame($activityToMerge, $this->cache->get($this->owner, '', $activityToMerge));
    }

    public function testGetWithUnknownHashAndNoMergeTargetReturnsNull(): void
    {
        $this->assertNull($this->cache->get($this->owner, 'unknown-hash'));
    }

    public function testGetWithUnknownHashDoesNotFallBackToTheGivenMergeTarget(): void
    {
        $activityToMerge = new Training()->setAccount($this->owner)->setDistance(5.0);

        $this->assertNull($this->cache->get($this->owner, 'unknown-hash', $activityToMerge));
        $this->assertSame(5.0, $activityToMerge->getDistance());
    }

    public function testCachingSimpleActivity(): void
    {
        $activity = new Training()->setAccount($this->owner)->setDistance(10.0)->setS(3476.0);

        $hash = $this->cache->save($activity);
        $cached = $this->cache->get($this->accountWithId(1), $hash);

        $this->assertInstanceOf(Training::class, $cached);
        $this->assertSame(10.0, $cached->getDistance());
        $this->assertSame(3476.0, $cached->getS());
        $this->assertSame($this->owner->getId(), $cached->getAccount()->getId());
    }

    public function testFileNameIsAddedToTheSubmittedActivity(): void
    {
        $hash = $this->cache->save(new Training()->setAccount($this->owner)->setFileName('watch.fit'));

        $this->assertSame('watch.fit', $this->cache->get($this->owner, $hash, new Training()->setAccount($this->owner))?->getFileName());
    }

    public function testSaveProducesDifferentOpaqueTokensForDifferentActivities(): void
    {
        $hashA = $this->cache->save(new Training()->setAccount($this->owner));
        $hashB = $this->cache->save(new Training()->setAccount($this->owner));

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $hashA);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $hashB);
        $this->assertNotSame($hashA, $hashB);
    }

    public function testReadingDoesNotConsumeTheActivityBeforeExplicitRemoval(): void
    {
        $hash = $this->cache->save(new Training()->setAccount($this->owner));

        $cached = $this->cache->get($this->owner, $hash);
        $this->assertInstanceOf(Training::class, $cached);
        $this->assertEquals($cached, $this->cache->get($this->owner, $hash));

        $this->cache->remove($this->owner, $hash);

        $this->assertNull($this->cache->get($this->owner, $hash));
    }

    public function testAnotherAccountCannotReadMergeOrRemoveAnEntry(): void
    {
        $foreignAccount = $this->accountWithId(2);
        $hash = $this->cache->save(new Training()->setAccount($this->owner)->setDistance(10.0));
        $foreignTarget = new Training()->setAccount($foreignAccount)->setDistance(5.0)->setElapsedTime(60);

        $this->assertNull($this->cache->get($foreignAccount, $hash));
        $this->assertNull($this->cache->get($foreignAccount, $hash, $foreignTarget));
        $this->assertSame(60, $foreignTarget->getElapsedTime());

        $this->cache->remove($foreignAccount, $hash);

        $cached = $this->cache->get($this->owner, $hash);
        $this->assertInstanceOf(Training::class, $cached);
        $this->assertSame(10.0, $cached->getDistance());
    }

    public function testMergeRejectsATargetOwnedByAnotherAccount(): void
    {
        $hash = $this->cache->save(new Training()->setAccount($this->owner));
        $foreignTarget = new Training()->setAccount($this->accountWithId(2));

        $this->expectException(InvalidArgumentException::class);
        $this->cache->get($this->owner, $hash, $foreignTarget);
    }

    public function testCacheEntryWithUnexpectedOwnerIsNotReturned(): void
    {
        $item = $this->createStub(CacheItemInterface::class);
        $item->method('isHit')->willReturn(true);
        $item->method('get')->willReturn(new Training()->setAccount($this->accountWithId(2)));
        $pool = $this->createStub(CacheItemPoolInterface::class);
        $pool->method('getItem')->willReturn($item);

        $this->assertNull(new ActivityCache($pool)->get($this->owner, 'unexpected-entry'));
    }

    public function testOldUnscopedCacheEntriesAreNotRead(): void
    {
        $pool = new ArrayAdapter();
        $hash = str_repeat('a', 64);
        $item = $pool->getItem($hash);
        $item->set(new Training()->setAccount($this->owner));
        $pool->save($item);

        $this->assertNull(new ActivityCache($pool)->get($this->owner, $hash));
    }

    public function testCannotCacheAnActivityWithoutAnAccount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->cache->save(new Training());
    }

    public function testCannotCacheAnActivityForAnUnpersistedAccount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->cache->save(new Training()->setAccount(new Account(1_700_000_000)));
    }

    public function testCannotReadTheCacheForAnUnpersistedAccount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->cache->get(new Account(1_700_000_000), 'cached-activity');
    }

    public function testSaveThrowsWhenThePoolCannotPersistAnEntry(): void
    {
        $pool = $this->createStub(CacheItemPoolInterface::class);
        $pool->method('getItem')->willReturn(new ArrayAdapter()->getItem('upload'));
        $pool->method('save')->willReturn(false);

        $this->expectException(RuntimeException::class);
        new ActivityCache($pool)->save(new Training()->setAccount($this->owner));
    }

    public function testSimpleMerge(): void
    {
        $activityToCache = new Training();
        $activityToCache->setDistance(10.0);
        $activityToCache->setElapsedTime(3625);
        $activityToCache->setAccount($this->accountWithId(1));
        $activityToCache->setRoute(new Route()->setDistance(10.0));
        $activityToCache->setTrackdata(new Trackdata()->setDistance([0.0, 5.0, 10.0]));
        $activityToCache->setSwimdata(new Swimdata()->setPoolLength(5000));
        $activityToCache->setHrv(new Hrv()->setData([820, 800, 850]));
        $activityToCache->setRaceresult(new Raceresult()->setName('Foobar event'));

        $mergerAccount = $this->accountWithId(1);
        $activityToMerge = new Training();
        $activityToMerge->setAccount($mergerAccount);
        $activityToMerge->setDistance(12.3);

        $result = $this->cache->get($this->owner, $this->cache->save($activityToCache), $activityToMerge);

        $this->assertInstanceOf(Training::class, $result);
        $this->assertEqualsWithDelta(12.3, $result->getDistance(), PHP_FLOAT_EPSILON);
        $this->assertSame(3625, $result->getElapsedTime());
        $this->assertSame($mergerAccount, $result->getAccount());
        $this->assertSame($mergerAccount, $result->getRoute()?->getAccount());
        $this->assertSame($mergerAccount, $result->getTrackdata()?->getAccount());
        $this->assertSame($mergerAccount, $result->getSwimdata()?->getAccount());
        $this->assertSame($mergerAccount, $result->getHrv()?->getAccount());
        $this->assertSame($mergerAccount, $result->getRaceresult()?->getAccount());

        $this->assertEqualsWithDelta(10.0, $result->getRoute()->getDistance(), PHP_FLOAT_EPSILON);
        $this->assertEquals([0.0, 5.0, 10.0], $result->getTrackdata()->getDistance());
        $this->assertSame(5000, $result->getSwimdata()->getPoolLength());
        $this->assertEquals([820, 800, 850], $result->getHrv()->getData());
        $this->assertSame('Foobar event', $result->getRaceresult()->getName());
    }

    public function testMergeTransfersPowerWhenCachedActivityHasPowerCalculatedFlagSet(): void
    {
        $activityToCache = new Training()
            ->setAccount($this->owner)
            ->setPower(250)
            ->setPowerCalculated(true);

        $activityToMerge = new Training()->setAccount($this->owner)->setPower(999);

        $result = $this->cache->get($this->owner, $this->cache->save($activityToCache), $activityToMerge);
        $this->assertInstanceOf(Training::class, $result);

        $this->assertSame(250, $result->getPower());
    }

    public function testMergeDoesNotOverwritePowerWhenCachedActivityHasNoPowerCalculatedFlag(): void
    {
        $activityToCache = new Training()->setAccount($this->owner)->setPower(250);
        $this->assertNull($activityToCache->isPowerCalculated());

        $activityToMerge = new Training()->setAccount($this->owner)->setPower(999);

        $result = $this->cache->get($this->owner, $this->cache->save($activityToCache), $activityToMerge);
        $this->assertInstanceOf(Training::class, $result);

        $this->assertSame(999, $result->getPower());
    }
}
