<?php

declare(strict_types=1);

namespace App\Tests\Services;

use App\Services\PausingHttpClient;
use App\Services\ProviderPause;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

#[Group('default')]
final class PausingHttpClientTest extends TestCase
{
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock();
    }

    private function pausing(MockHttpClient $client): PausingHttpClient
    {
        return new PausingHttpClient($client, new ProviderPause(new ArrayAdapter(clock: $this->clock), new NullLogger()));
    }

    private function isAnswered(PausingHttpClient $client, string $url): bool
    {
        try {
            $client->request('GET', $url);

            return true;
        } catch (TransportExceptionInterface) {
            return false;
        }
    }

    public function testUnreachableProviderIsRequestedAgainAfterThePause(): void
    {
        $transport = new MockHttpClient([
            new MockResponse('', [
                'error' => 'Connection refused',
            ]),
            new MockResponse('other provider'),
            new MockResponse('available again'),
        ]);
        $client = $this->pausing($transport);

        $this->assertFalse($this->isAnswered($client, 'https://weather.example/a'));
        $this->assertFalse($this->isAnswered($client, 'https://weather.example/b'));
        $this->assertTrue($this->isAnswered($client, 'https://elevation.example/'));
        $this->assertSame(2, $transport->getRequestsCount());

        $this->clock->sleep(ProviderPause::SECONDS + 1);

        $this->assertSame('available again', $client->request('GET', 'https://weather.example/a')->getContent());
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function provideStatusCodes(): iterable
    {
        yield 'success' => [200, 2];
        yield 'invalid credentials' => [401, 2];
        yield 'unknown place' => [404, 2];
        yield 'rate limit' => [429, 1];
        yield 'internal error' => [500, 1];
        yield 'bad gateway' => [502, 1];
        yield 'maintenance' => [503, 1];
        yield 'gateway timeout' => [504, 1];
    }

    #[DataProvider('provideStatusCodes')]
    public function testOnlyUnavailableProvidersArePaused(int $statusCode, int $expectedRequests): void
    {
        $transport = new MockHttpClient(static fn (): MockResponse => new MockResponse('', [
            'http_code' => $statusCode,
        ]));
        $client = $this->pausing($transport);

        $this->assertSame($statusCode, $client->request('GET', 'https://weather.example/')->getStatusCode());
        $this->isAnswered($client, 'https://weather.example/');

        $this->assertSame($expectedRequests, $transport->getRequestsCount());
    }

    public function testOptionsAndStreamsOfTheDecoratedClientAreAvailable(): void
    {
        $response = new MockResponse('content');
        $client = $this->pausing(new MockHttpClient($response))
            ->withOptions([
                'headers' => [
                    'X-Test' => 'yes',
                ],
            ]);

        $isComplete = false;
        foreach ($client->stream($client->request('GET', 'https://weather.example/')) as $chunk) {
            $isComplete = $chunk->isLast();
        }

        $this->assertTrue($isComplete);
        $this->assertContains('X-Test: yes', $response->getRequestOptions()['headers']);
    }
}
