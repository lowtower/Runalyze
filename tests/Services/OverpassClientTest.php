<?php

declare(strict_types=1);

namespace App\Tests\Services;

use App\Services\OverpassClient;
use App\Services\ProviderPause;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[Group('default')]
final class OverpassClientTest extends TestCase
{
    private const string FIRST = 'https://first.example.org/api';

    private const string SECOND = 'https://second.example.org/api';

    private MockClock $clock;

    /**
     * @var list<string>
     */
    private array $requestedUrls = [];

    /**
     * @var list<float>
     */
    private array $timeouts = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-01-01 00:00:00 UTC');
    }

    /**
     * @param list<MockResponse> $responses
     * @param array<array-key, string|null> $urls
     */
    private function createClient(array $responses, array $urls = [self::FIRST, self::SECOND], int $secondsPerRequest = 0): OverpassClient
    {
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses, $secondsPerRequest): MockResponse {
            $this->requestedUrls[] = $url;
            $this->timeouts[] = $options['timeout'];
            $this->clock->sleep($secondsPerRequest);

            return array_shift($responses) ?? self::fail('Unexpected request to ' . $url);
        });

        return new OverpassClient($urls, '', $httpClient, $this->clock, new ProviderPause(new ArrayAdapter(clock: $this->clock), new NullLogger()), new NullLogger());
    }

    private static function failure(int $status): MockResponse
    {
        return new MockResponse('', [
            'http_code' => $status,
        ]);
    }

    public function testNextServerIsNotRequestedWhenTheFirstOneAnswers(): void
    {
        $this->assertSame('ok', $this->createClient([new MockResponse('ok')])->query('query'));
        $this->assertSame([self::FIRST], $this->requestedUrls);
    }

    #[DataProvider('provideServerFailures')]
    public function testNextServerAnswersImmediatelyWhenTheFirstOneFails(MockResponse $failure): void
    {
        $client = $this->createClient([$failure, new MockResponse('ok')]);

        $this->assertSame('ok', $client->query('query'));
        $this->assertSame([self::FIRST, self::SECOND], $this->requestedUrls);
        $this->assertSame('00:00:00', $this->clock->now()->format('H:i:s'));
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function provideServerFailures(): iterable
    {
        yield 'gateway timeout' => [self::failure(504)];
        yield 'rate limit' => [self::failure(429)];
        yield 'access denied' => [self::failure(403)];
        yield 'no connection' => [new MockResponse('', [
            'error' => 'Connection refused',
        ])];
    }

    public function testFailedServerIsSkippedDuringItsPause(): void
    {
        $client = $this->createClient([self::failure(504), new MockResponse('ok'), new MockResponse('ok'), new MockResponse('ok')]);

        $client->query('first query');
        $client->query('second query');
        $this->clock->sleep(ProviderPause::SECONDS + 1);
        $client->query('third query');

        $this->assertSame([self::FIRST, self::SECOND, self::SECOND, self::FIRST], $this->requestedUrls);
    }

    public function testOnlyTheLastServerIsRetried(): void
    {
        $client = $this->createClient([self::failure(504), self::failure(504), self::failure(504), new MockResponse('ok')]);

        $this->assertSame('ok', $client->query('query'));
        $this->assertSame([self::FIRST, self::SECOND, self::SECOND, self::SECOND], $this->requestedUrls);
        $this->assertSame('00:00:15', $this->clock->now()->format('H:i:s'));
    }

    public function testClientIsPausedOnlyWhenAllServersAreNotAvailable(): void
    {
        $client = $this->createClient([self::failure(500), new MockResponse('ok'), self::failure(500)]);

        $client->query('first query');
        $this->assertFalse($client->isPaused());

        try {
            $client->query('second query');
            $this->fail('The failure of the last server must be reported.');
        } catch (RuntimeException) {
            $this->assertTrue($client->isPaused());
        }

        $this->expectExceptionMessageIsOrContains('Overpass was not available recently');
        $client->query('third query');
    }

    public function testRejectedQueryIsNotSentToTheNextServer(): void
    {
        $client = $this->createClient([self::failure(400)]);

        try {
            $client->query('invalid query');
            $this->fail('The rejected query must be reported.');
        } catch (RuntimeException) {
            $this->assertSame([self::FIRST], $this->requestedUrls);
            $this->assertFalse($client->isPaused());
        }
    }

    public function testIncompleteAnswerIsReplacedByTheNextServerWithoutAPause(): void
    {
        $client = $this->createClient([new MockResponse('aborted'), new MockResponse('ok'), new MockResponse('ok')]);
        $isComplete = static fn (string $content): bool => $content === 'ok';

        $this->assertSame('ok', $client->query('query', isComplete: $isComplete));
        $this->assertSame('ok', $client->query('query', isComplete: $isComplete));
        $this->assertSame([self::FIRST, self::SECOND, self::FIRST], $this->requestedUrls);
    }

    public function testServersShareTheTimeOfAWaitingUser(): void
    {
        $client = $this->createClient([self::failure(504), new MockResponse('ok')], secondsPerRequest: 5);

        $client->query('query', isUserWaiting: true);

        $this->assertEqualsWithDelta([15.0, 25.0], $this->timeouts, 0.001);
    }

    public function testBlankEntriesInTheServerListAreIgnored(): void
    {
        $client = $this->createClient([new MockResponse('ok')], ['', ' ' . self::SECOND . ' ', null]);

        $client->query('query');

        $this->assertSame([self::SECOND], $this->requestedUrls);
        $this->assertFalse($this->createClient([], [''])->isConfigured());
        $this->assertFalse($this->createClient([], [])->isPaused());
    }
}
