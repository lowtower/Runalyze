<?php

declare(strict_types=1);

namespace App\Services;

use Monolog\Attribute\WithMonologChannel;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

/**
 * Requests to an unavailable provider fail immediately for a short time,
 * so that an import of many activities does not wait for the timeout again and again.
 */
#[WithMonologChannel('external_services')]
final readonly class PausingHttpClient implements HttpClientInterface
{
    /**
     * @var int [s]
     */
    public const int PAUSE = 60;

    private const array STATUS_CODES = [
        Response::HTTP_TOO_MANY_REQUESTS,
        Response::HTTP_SERVICE_UNAVAILABLE,
    ];

    public function __construct(
        #[Autowire(service: 'external_provider.client')]
        private HttpClientInterface $client,
        #[Autowire(service: 'app.cache.external_providers')]
        private CacheItemPoolInterface $cache,
        private LoggerInterface $logger
    ) {}

    /**
     * @param array<string, mixed> $options
     *
     * @throws TransportExceptionInterface if the provider is not reachable or paused
     */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        if ($this->cache->hasItem($this->cacheKey($host))) {
            throw new TransportException(sprintf('%s was not available recently and is not requested at the moment.', $host));
        }

        try {
            $response = $this->client->request($method, $url, $options);
            $response->getContent(false);
            $isUnavailable = in_array($response->getStatusCode(), self::STATUS_CODES, true);
        } catch (TransportExceptionInterface $exception) {
            $this->pause($host);

            throw $exception;
        }

        if ($isUnavailable) {
            $this->pause($host);
        }

        return $response;
    }

    public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
    {
        return $this->client->stream($responses, $timeout);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function withOptions(array $options): static
    {
        return new self($this->client->withOptions($options), $this->cache, $this->logger);
    }

    private function pause(string $host): void
    {
        $this->cache->save(
            $this->cache->getItem($this->cacheKey($host))
                ->set(true)
                ->expiresAfter(self::PAUSE)
        );
        $this->logger->warning('{host} is not available and is not requested for {seconds} seconds.', [
            'host' => $host,
            'seconds' => self::PAUSE,
        ]);
    }

    private function cacheKey(string $host): string
    {
        return hash('xxh128', $host);
    }
}
