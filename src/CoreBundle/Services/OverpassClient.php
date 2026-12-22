<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class OverpassClient
{
    public const int TIMEOUT = 180;

    private const array RETRY_DELAYS = [5, 10];

    public function __construct(
        private HttpClientInterface $client,
        private ClockInterface $clock
    ) {}

    /**
     * @throws RuntimeException when the provider fails or the retry budget is exhausted
     */
    public function query(string $url, string $proxy, string $payload, LoggerInterface $logger): string
    {
        $options = [
            'body' => 'data=' . $payload,
            'timeout' => self::TIMEOUT,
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
                $delay = self::RETRY_DELAYS[$attempt] ?? null;
                if ($delay === null || ! in_array($status, [429, 502, 503, 504], true)) {
                    $logger->error('RouteNameEvalOsm: Overpass-API request failed.', [
                        'exception' => $exception,
                    ]);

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
