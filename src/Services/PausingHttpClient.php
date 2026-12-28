<?php

declare(strict_types=1);

namespace App\Services;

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
final readonly class PausingHttpClient implements HttpClientInterface
{
    /**
     * Key of the option "extra" for a callable(ResponseInterface): bool,
     * which recognizes unavailable providers that do not use the HTTP status code.
     */
    public const string IS_UNAVAILABLE = 'is_unavailable';

    public function __construct(
        #[Autowire(service: 'external_provider.client')]
        private HttpClientInterface $client,
        private ProviderPause $providerPause
    ) {}

    /**
     * @param array<string, mixed> $options
     *
     * @throws TransportExceptionInterface if the provider is not reachable or paused
     */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        if ($this->providerPause->isActive($url)) {
            throw new TransportException(sprintf('%s was not available recently and is not requested at the moment.', $this->providerPause->host($url)));
        }

        try {
            $response = $this->client->request($method, $url, $options);
            $response->getContent(false);
            $isUnavailable = $response->getStatusCode() === Response::HTTP_TOO_MANY_REQUESTS
                || $response->getStatusCode() >= Response::HTTP_INTERNAL_SERVER_ERROR
                || (isset($options['extra'][self::IS_UNAVAILABLE]) && $options['extra'][self::IS_UNAVAILABLE]($response));
        } catch (TransportExceptionInterface $exception) {
            $this->providerPause->start($url);

            throw $exception;
        }

        if ($isUnavailable) {
            $this->providerPause->start($url);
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
        return new self($this->client->withOptions($options), $this->providerPause);
    }
}
