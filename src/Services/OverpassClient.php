<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RuntimeException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use UnexpectedValueException;

/**
 * Requests the configured Overpass servers in their order until one of them answers.
 */
#[WithMonologChannel('external_services')]
final readonly class OverpassClient
{
    public const int TIMEOUT = 180;

    /**
     * All servers together must answer within this time.
     *
     * @var int [s]
     */
    public const int TIMEOUT_FOR_WAITING_USER = 30;

    private const array RETRY_DELAYS = [5, 10];

    /**
     * @var list<string>
     */
    private array $urls;

    /**
     * @param array<array-key, string|null> $urls
     */
    public function __construct(
        #[Autowire(param: 'app.osm_overpass_urls')]
        array $urls,
        #[Autowire(param: 'app.osm_overpass_proxy')]
        private string $proxy,
        private HttpClientInterface $client,
        private ClockInterface $clock,
        private ProviderPause $providerPause,
        private LoggerInterface $logger
    ) {
        $this->urls = array_values(array_filter(
            array_map(static fn (?string $url): string => trim((string) $url), $urls),
            static fn (string $url): bool => $url !== ''
        ));
    }

    public function isConfigured(): bool
    {
        return $this->urls !== [];
    }

    public function isPaused(): bool
    {
        return $this->isConfigured() && $this->availableUrls() === [];
    }

    /**
     * Only the last available server gets several attempts, because the next server answers sooner than a retry.
     *
     * @param (Closure(string): bool)|null $isComplete recognizes answers of a query that a server aborted, because their status is 200
     *
     * @throws RuntimeException when all servers fail or are paused, or when a server rejects the query
     */
    public function query(string $payload, bool $isUserWaiting = false, ?Closure $isComplete = null): string
    {
        $urls = $this->availableUrls();
        if ($urls === []) {
            throw new RuntimeException('Overpass was not available recently and is not requested at the moment.');
        }

        $deadline = (float) $this->clock->now()->format('U.u') + self::TIMEOUT_FOR_WAITING_USER;

        $failure = null;

        foreach ($urls as $index => $url) {
            $remainingUrls = count($urls) - $index;
            $timeout = self::TIMEOUT;
            if ($isUserWaiting) {
                $timeout = max(1.0, ($deadline - (float) $this->clock->now()->format('U.u')) / $remainingUrls);
            }

            try {
                $content = $this->request($url, $payload, $timeout, $isUserWaiting, $remainingUrls === 1 && ! $isUserWaiting ? self::RETRY_DELAYS : []);
                if ($isComplete instanceof Closure && ! $isComplete($content)) {
                    throw new UnexpectedValueException('The server aborted the query.');
                }

                return $content;
            } catch (ExceptionInterface|UnexpectedValueException $exception) {
                $this->logger->log($remainingUrls === 1 ? LogLevel::ERROR : LogLevel::WARNING, 'Request to Overpass server {host} failed.', [
                    'host' => $this->providerPause->host($url),
                    'exception' => $exception,
                ]);

                $status = $this->statusOf($exception);
                $isUnavailable = $exception instanceof ExceptionInterface && ($status === null || $status === Response::HTTP_TOO_MANY_REQUESTS || $status >= Response::HTTP_INTERNAL_SERVER_ERROR);
                if ($isUnavailable) {
                    $this->providerPause->start($url);
                }

                $failure = $exception;
                if ($status === Response::HTTP_BAD_REQUEST) {
                    break;
                }
            }
        }

        throw new RuntimeException('Route evaluation result in error: ' . $failure->getMessage(), 0, $failure);
    }

    /**
     * @param list<int> $retryDelays [s]
     *
     * @throws ExceptionInterface
     */
    private function request(string $url, string $payload, float $timeout, bool $isUserWaiting, array $retryDelays): string
    {
        $options = [
            'body' => 'data=' . $payload,
            'timeout' => $timeout,
            'max_duration' => $isUserWaiting ? $timeout : 0,
            'headers' => [
                'User-Agent' => 'Runalyze/5.0.0 host-' . gethostname(),
            ],
        ];
        if ($this->proxy !== '') {
            $options['proxy'] = $this->proxy;
        }

        while (true) {
            try {
                return $this->client->request('POST', $url, $options)->getContent();
            } catch (HttpExceptionInterface $exception) {
                $delay = array_shift($retryDelays);
                if ($delay === null || ! in_array($this->statusOf($exception), [429, 502, 503, 504], true)) {
                    throw $exception;
                }

                $this->logger->warning('Overpass returned {status}. Retrying in {delay} seconds.', [
                    'status' => $this->statusOf($exception),
                    'delay' => $delay,
                ]);
                $this->clock->sleep($delay);
            }
        }
    }

    private function statusOf(ExceptionInterface|UnexpectedValueException $exception): ?int
    {
        return $exception instanceof HttpExceptionInterface ? $exception->getResponse()->getStatusCode() : null;
    }

    /**
     * @return list<string>
     */
    private function availableUrls(): array
    {
        return array_values(array_filter($this->urls, fn (string $url): bool => ! $this->providerPause->isActive($url)));
    }
}
