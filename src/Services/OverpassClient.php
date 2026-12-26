<?php

declare(strict_types=1);

namespace App\Services;

use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class OverpassClient
{
    public const int TIMEOUT = 180;

    /**
     * @var int [s]
     */
    public const int TIMEOUT_FOR_WAITING_USER = 30;

    private const array RETRY_DELAYS = [5, 10];

    public function __construct(
        private HttpClientInterface $client,
        private ClockInterface $clock,
        private ProviderPause $providerPause
    ) {}

    /**
     * @throws RuntimeException when the provider fails, is paused or the retry budget is exhausted
     */
    public function query(string $url, string $proxy, string $payload, LoggerInterface $logger, bool $isUserWaiting = false): string
    {
        if ($this->providerPause->isActive($url)) {
            throw new RuntimeException('Overpass was not available recently and is not requested at the moment.');
        }

        $options = [
            'body' => 'data=' . $payload,
            'timeout' => $isUserWaiting ? self::TIMEOUT_FOR_WAITING_USER : self::TIMEOUT,
            'max_duration' => $isUserWaiting ? self::TIMEOUT_FOR_WAITING_USER : 0,
            'headers' => [
                'User-Agent' => 'Runalyze/5.0.0 host-' . gethostname(),
            ],
        ];
        if ($proxy !== '') {
            $options['proxy'] = $proxy;
        }

        $attempt = 0;
        while (true) {
            try {
                return $this->client->request('POST', $url, $options)->getContent();
            } catch (ExceptionInterface $exception) {
                $status = $exception instanceof HttpExceptionInterface ? $exception->getResponse()->getStatusCode() : null;
                $delay = $isUserWaiting ? null : self::RETRY_DELAYS[$attempt] ?? null;
                if ($delay === null || ! in_array($status, [429, 502, 503, 504], true)) {
                    $logger->error('RouteNameEvalOsm: Overpass-API request failed.', [
                        'exception' => $exception,
                    ]);

                    if ($status === null || $status === Response::HTTP_TOO_MANY_REQUESTS || $status >= Response::HTTP_INTERNAL_SERVER_ERROR) {
                        $this->providerPause->start($url);
                    }

                    throw new RuntimeException('Route evaluation result in error: ' . $exception->getMessage(), 0, $exception);
                }

                $logger->warning('Overpass returned {status}. Retrying in {delay} seconds.', [
                    'status' => $status,
                    'delay' => $delay,
                ]);
                ++$attempt;
                $this->clock->sleep($delay);
            }
        }
    }
}
