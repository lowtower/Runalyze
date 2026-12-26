<?php

declare(strict_types=1);

namespace App\Services;

use Monolog\Attribute\WithMonologChannel;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Remembers for a short time that a provider is not available, separately for every host.
 */
#[WithMonologChannel('external_services')]
final readonly class ProviderPause
{
    /**
     * @var int [s]
     */
    public const int SECONDS = 60;

    public function __construct(
        #[Autowire(service: 'app.cache.external_providers')]
        private CacheItemPoolInterface $cache,
        private LoggerInterface $logger
    ) {}

    public function isActive(string $url): bool
    {
        return $this->cache->hasItem($this->cacheKey($this->host($url)));
    }

    public function start(string $url): void
    {
        $host = $this->host($url);

        $this->cache->save(
            $this->cache->getItem($this->cacheKey($host))
                ->set(true)
                ->expiresAfter(self::SECONDS)
        );
        $this->logger->warning('{host} is not available and is not requested for {seconds} seconds.', [
            'host' => $host,
            'seconds' => self::SECONDS,
        ]);
    }

    public function host(string $url): string
    {
        return (string) parse_url($url, PHP_URL_HOST);
    }

    private function cacheKey(string $host): string
    {
        return hash('xxh128', $host);
    }
}
