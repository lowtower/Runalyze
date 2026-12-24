<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Config;

use PHPUnit\Framework\Attributes\Group;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\RateLimiter\LimiterStateInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

#[Group('requiresKernel')]
final class RateLimiterTest extends KernelTestCase
{
    private const array LIMITS = [
        'registration_ip' => ['registration', 10],
        'password_recovery_ip' => ['password_recovery', 10],
        'password_recovery_account' => ['password_recovery', 3],
        'backup_generation_account' => ['generation', 3],
        'poster_generation_account' => ['generation', 10],
    ];

    public function testCountersSurviveKernelRestartsAndRemainIndependentForTheSameKey(): void
    {
        $key = bin2hex(random_bytes(16));

        foreach (self::LIMITS as $name => [, $limit]) {
            $factory = self::getContainer()->get('limiter.' . $name);
            $this->assertInstanceOf(RateLimiterFactoryInterface::class, $factory);
            $this->assertTrue($factory->create($key)->consume($limit)->isAccepted(), $name);
        }

        self::ensureKernelShutdown();
        foreach (self::LIMITS as $name => [$pool]) {
            $cache = self::getContainer()->get('app.cache.' . $pool);
            $this->assertInstanceOf(CacheItemPoolInterface::class, $cache);
            $storage = new CacheStorage($cache);
            $id = $name . '-' . $key;
            $this->assertInstanceOf(LimiterStateInterface::class, $storage->fetch($id), $name);

            $factory = self::getContainer()->get('limiter.' . $name);
            $this->assertInstanceOf(RateLimiterFactoryInterface::class, $factory);
            $limiter = $factory->create($key);
            $this->assertFalse($limiter->consume()->isAccepted(), $name);
            $limiter->reset();
            $this->assertNull($storage->fetch($id), $name);
        }
    }
}
