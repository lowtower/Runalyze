<?php

declare(strict_types=1);

namespace App\Tests\Services\RouteNameEvaluation;

use App\Component\Sport\InternalSport;
use App\Entity\Route;
use App\Entity\Sport;
use App\Services\OverpassClient;
use App\Services\ProviderPause;
use App\Services\RouteNameEvaluation\OsmCsvData;
use App\Services\RouteNameEvaluation\OsmCsvDataCollection;
use App\Services\RouteNameEvaluation\RouteNameEvalOsm;
use App\Services\RouteNameEvaluation\RouteNameEvalResult;
use App\Services\RouteNameEvaluation\TrackSimplifier;
use Exception;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use RuntimeException;
use Stringable;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

final class RouteNameEvalOsmRecordingLogger extends AbstractLogger
{
    /**
     * @var array<int, array{level: mixed, message: string, context: array<mixed>}>
     */
    public array $records = [];

    /**
     * @param array<mixed> $context
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [
            'level' => $level,
            'message' => (string) $message,
            'context' => $context,
        ];
    }
}

#[\PHPUnit\Framework\Attributes\Group('default')]
final class RouteNameEvalOsmTest extends TestCase
{
    private const string API_URL = 'http://example.test/api';

    private const string COMPLETE_ANSWER = "count\t\t\t\t\t\t\t\t\t\t\t\n";

    private const string COMPLETE_ROWS = "count|||||||||||\n";

    private RouteNameEvalOsm $underTest;

    private MockClock $clock;

    private OsmCsvDataCollection&Stub $coll;

    /**
     * @var list<array{method: string, url: string, options: array<mixed>}>
     */
    private array $history = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-01-01 00:00:00 UTC');
        $this->underTest = $this->createService(new MockHttpClient());
        $this->coll = $this->createStub(OsmCsvDataCollection::class);
    }

    /**
     * @param list<string> $urls
     */
    private function createService(
        MockHttpClient $client,
        string $proxy = '',
        LoggerInterface $logger = new NullLogger(),
        array $urls = [self::API_URL]
    ): RouteNameEvalOsm {
        $overpass = new OverpassClient($urls, $proxy, $client, $this->clock, new ProviderPause(new ArrayAdapter(clock: $this->clock), new NullLogger()), $logger);

        return new RouteNameEvalOsm($overpass, new TrackSimplifier(), $logger);
    }

    private function getSportRunning(): Sport
    {
        $s = new Sport();
        $s->setInternalSportId(InternalSport::Running->value);

        return $s;
    }

    private function getSportMountain(): Sport
    {
        $s = new Sport();
        $s->setInternalSportId(InternalSport::Mountaineering->value);

        return $s;
    }

    private function createRouteWithCoordinates(int $pointCount, float $latStart = 47.0, float $lonStart = 11.0, float $step = 0.0005): Route
    {
        $lats = [];
        $lons = [];

        for ($i = 0; $i < $pointCount; $i++) {
            $lats[] = $latStart + $i * $step;
            $lons[] = $lonStart + $i * $step;
        }

        $route = new Route();
        $route->setLatitudesAndLongitudes($lats, $lons);
        $route->synchronizeMinMaxGeohashIfRequired();

        return $route;
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function createClientWithResponses(array $responses): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->history[] = [
                'method' => $method,
                'url' => $url,
                'options' => $options,
            ];

            $response = array_shift($responses);
            if (! $response instanceof MockResponse) {
                throw new LogicException('No mock response configured for HTTP request.');
            }

            return $response;
        });
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function createServiceWithResponses(
        array $responses,
        string $proxy = '',
        LoggerInterface $logger = new NullLogger()
    ): RouteNameEvalOsm {
        return $this->createService($this->createClientWithResponses($responses), $proxy, $logger);
    }

    private function invokeRequest(RouteNameEvalOsm $service, string $payload): string
    {
        return new ReflectionMethod($service, 'request')->invoke($service, $payload);
    }

    private function invokeCreateOsmPayload(RouteNameEvalOsm $service, Route $route, float $distance): string
    {
        return new ReflectionMethod($service, 'createOsmPayload')->invoke($service, $route, $distance);
    }

    /**
     * @param string[] $peaks
     * @param string[] $places
     * @param string[] $huts
     * @param string[] $ways
     * @param string[] $infos
     */
    private function arrangeCategoryNames(array $peaks, array $places, array $huts, array $ways, array $infos): void
    {
        $this->coll->method('getNames')
            ->willReturnMap([
                [OsmCsvData::CAT_PEAK, $peaks],
                [OsmCsvData::CAT_PLACE, $places],
                [OsmCsvData::CAT_HUT, $huts],
                [OsmCsvData::CAT_WAY, $ways],
                [OsmCsvData::CAT_INFO, $infos],
            ]);
    }

    /**
     * @param string[] $peaks
     * @param string[] $places
     * @param string[] $huts
     * @param string[] $ways
     * @param string[] $infos
     */
    #[DataProvider('categoryCombinations')]
    public function testCreateResultCombinesCategoriesIntoNamesAndNotes(
        array $peaks,
        array $places,
        array $huts,
        array $ways,
        array $infos,
        string $expectedNames,
        string $expectedNotes
    ): void {
        $this->arrangeCategoryNames($peaks, $places, $huts, $ways, $infos);

        $result = $this->underTest->createResult($this->getSportRunning(), $this->coll);
        $this->assertInstanceOf(\App\Services\RouteNameEvaluation\RouteNameEvalResult::class, $result);

        $this->assertSame($expectedNames, $result->getNames());
        $this->assertSame($expectedNotes, $result->getNotes());
    }

    /**
     * @return iterable<string, array{list<string>, list<string>, list<string>, list<string>, list<string>, string, string}>
     */
    public static function categoryCombinations(): iterable
    {
        yield 'all categories filled' => [
            ['apeak1', 'apeak2'], ['aplace'], ['ahut'], ['away'], ['ainfo'],
            'apeak1 - apeak2 - aplace',
            "Verpflegung: ahut\nWege: away\nInfo: ainfo\n",
        ];
        yield 'only peak' => [
            ['apeak1'], [], [], [], [],
            'apeak1',
            '',
        ];
        yield 'peak and hut missing' => [
            [], ['aplace1', 'aplace2'], [], ['away'], ['ainfo'],
            'aplace1 - aplace2',
            "Wege: away\nInfo: ainfo\n",
        ];
        yield 'only places' => [
            [], ['aplace1', 'aplace2'], [], [], [],
            'aplace1 - aplace2',
            '',
        ];
        yield 'peak and place missing' => [
            [], [], ['ahut1', 'ahut2'], ['away1', 'away2'], ['ainfo'],
            'ahut1 - ahut2 - away1 - away2',
            "Info: ainfo\n",
        ];
        yield 'peak, place and hut missing' => [
            [], [], [], ['away1', 'away2'], ['ainfo'],
            'away1 - away2',
            "Info: ainfo\n",
        ];
        yield 'only infos' => [
            [], [], [], [], ['ainfo1', 'ainfo2'],
            'ainfo1 - ainfo2',
            '',
        ];
    }

    public function testCreateResultReturnsNullWhenAllCategoriesAreEmpty(): void
    {
        $this->arrangeCategoryNames([], [], [], [], []);

        $this->assertNull($this->underTest->createResult($this->getSportRunning(), $this->coll));
    }

    public function testCreateResultListsHutAsNoteForRunningButAsNameForMountaineering(): void
    {
        $this->arrangeCategoryNames([], ['aplace'], ['ahut'], [], []);

        $runningResult = $this->underTest->createResult($this->getSportRunning(), $this->coll);
        $this->assertInstanceOf(\App\Services\RouteNameEvaluation\RouteNameEvalResult::class, $runningResult);

        $this->assertSame('aplace', $runningResult->getNames());
        $this->assertSame("Verpflegung: ahut\n", $runningResult->getNotes());

        $mountainResult = $this->underTest->createResult($this->getSportMountain(), $this->coll);
        $this->assertInstanceOf(\App\Services\RouteNameEvaluation\RouteNameEvalResult::class, $mountainResult);

        $this->assertSame('aplace - ahut', $mountainResult->getNames());
        $this->assertSame('', $mountainResult->getNotes());
    }

    public function testCreateResultUsesAtMostSevenNames(): void
    {
        $places = [];
        for ($i = 0; $i < 8; $i++) {
            $places[] = str_repeat((string) $i, 32);
        }

        $this->arrangeCategoryNames([], $places, [], [], []);

        $result = $this->underTest->createResult($this->getSportRunning(), $this->coll);

        $this->assertSame(implode(' - ', array_slice($places, 0, 7)), $result?->getNames());
    }

    public function testEvaluateReturnsNullImmediatelyWhenUrlIsEmpty(): void
    {
        $service = $this->createService($this->createClientWithResponses([]), urls: []);

        $result = $service->evaluate($this->getSportRunning(), $this->createRouteWithCoordinates(5), 5.0);

        $this->assertNull($result);
    }

    public function testRouteWithoutCoordinatesIsNotRequested(): void
    {
        $service = $this->createServiceWithResponses([]);

        $this->assertNull($service->evaluate($this->getSportRunning(), new Route(), 5.0));
        $this->assertSame([], $this->history);
    }

    public function testRouteWithoutDistanceIsNotRequested(): void
    {
        $service = $this->createServiceWithResponses([]);

        $this->assertNull($service->evaluate($this->getSportRunning(), $this->createRouteWithCoordinates(5), 0.0));
        $this->assertSame([], $this->history);
    }

    public function testEvaluateReturnsNullWhenNoElementIsFound(): void
    {
        $service = $this->createServiceWithResponses([new MockResponse(self::COMPLETE_ANSWER)]);

        $result = $service->evaluate($this->getSportRunning(), $this->createRouteWithCoordinates(20), 5.0);

        $this->assertNull($result);
        $this->assertCount(1, $this->history, 'exactly one HTTP request should have been made');
    }

    public function testAbortedQueryIsReportedInsteadOfAnEmptyResult(): void
    {
        $service = $this->createServiceWithResponses([new MockResponse("@type\tname\n")]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('The server aborted the query.');

        $service->evaluate($this->getSportRunning(), $this->createRouteWithCoordinates(20), 5.0);
    }

    public function testEvaluateThrowsAndLogsErrorForNonSuccessStatusCode(): void
    {
        $logger = new RouteNameEvalOsmRecordingLogger();
        $service = $this->createServiceWithResponses([new MockResponse('Internal Server Error', [
            'http_code' => 500,
        ])], logger: $logger);

        try {
            $service->evaluate($this->getSportRunning(), $this->createRouteWithCoordinates(20), 5.0);
            self::fail('Expected exception was not thrown.');
        } catch (Exception $exception) {
            $this->assertStringContainsString('Route evaluation result in error', $exception->getMessage());
        }

        $errors = array_values(array_filter($logger->records, static fn (array $r): bool => $r['level'] === 'error'));
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('Request to Overpass server', $errors[0]['message']);
    }

    public function testEvaluateThrowsAndLogsErrorWhenHttpClientThrowsTransportException(): void
    {
        $logger = new RouteNameEvalOsmRecordingLogger();
        $service = $this->createServiceWithResponses([
            new MockResponse('', [
                'error' => 'Could not resolve host',
            ]),
        ], logger: $logger);

        try {
            $service->evaluate($this->getSportRunning(), $this->createRouteWithCoordinates(20), 5.0);
            self::fail('Expected exception was not thrown.');
        } catch (Exception $exception) {
            $this->assertStringContainsString('Route evaluation result in error', $exception->getMessage());
        }

        $errors = array_values(array_filter($logger->records, static fn (array $r): bool => $r['level'] === 'error'));
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('Request to Overpass server', $errors[0]['message']);
        $this->assertInstanceOf(TransportExceptionInterface::class, $errors[0]['context']['exception']);
    }

    public function testEvaluateReturnsCombinedNameAndNotesOnSuccessfulResponse(): void
    {
        $pipeSeparatedCsv = '@type|name|name:de|place|traffic_sign|tourism|landuse|natural|ele|hiking|sac_scale|amenity' . PHP_EOL
              . 'node|Kramerspitz||||||peak|1985|||' . PHP_EOL
              . 'node|Königsstand||||||peak|1453|||' . PHP_EOL
              . 'node|Wandergebiet Kramer||||information||||||' . PHP_EOL
              . 'way|Kramersteig||||||||yes|hiking|' . PHP_EOL
              . 'relation|See||||||water||||' . PHP_EOL
              . 'way|Kellerleitensteig||||||||yes|hiking|' . PHP_EOL
              . 'node|Garmisch||town||||||||' . PHP_EOL
              . 'way|Kramersteig||||||||yes|hiking|' . PHP_EOL
              . 'way|Kramerplateauweg||||||||yes|hiking|';

        $rawTabSeparatedCsv = str_replace('|', "\t", $pipeSeparatedCsv);
        $service = $this->createServiceWithResponses([new MockResponse($rawTabSeparatedCsv . PHP_EOL . self::COMPLETE_ANSWER)]);

        $result = $service->evaluate($this->getSportRunning(), $this->createRouteWithCoordinates(20), 5.0);

        $this->assertInstanceOf(RouteNameEvalResult::class, $result);
        $this->assertSame('Kramerspitz - Königsstand - Garmisch - See', $result->getNames());
        $this->assertSame("Wege: Kellerleitensteig, Kramerplateauweg, Kramersteig\nInfo: Wandergebiet Kramer\n", $result->getNotes());
    }

    public function testRateLimitAndGatewayFailuresRetryTheSameQueryWithBoundedBackoff(): void
    {
        $service = $this->createServiceWithResponses([
            new MockResponse('', [
                'http_code' => 429,
            ]),
            new MockResponse('', [
                'http_code' => 502,
            ]),
            new MockResponse(self::COMPLETE_ANSWER),
        ]);

        $this->assertSame(self::COMPLETE_ROWS, $this->invokeRequest($service, 'query'));
        $this->assertSame('00:00:15', $this->clock->now()->format('H:i:s'));
        $this->assertSame(['data=query', 'data=query', 'data=query'], array_column(array_column($this->history, 'options'), 'body'));
    }

    public function testGatewayErrorsStopAfterThreeAttempts(): void
    {
        $responses = [];
        foreach ([503, 504, 503] as $status) {
            $responses[] = new MockResponse('', [
                'http_code' => $status,
            ]);
        }

        try {
            $this->invokeRequest($this->createServiceWithResponses($responses), 'query');
            $this->fail('The last gateway error must be reported.');
        } catch (RuntimeException $exception) {
            $this->assertInstanceOf(HttpExceptionInterface::class, $exception->getPrevious());
        }
        $this->assertCount(3, $this->history);
        $this->assertSame('00:00:15', $this->clock->now()->format('H:i:s'));
    }

    public function testIdleTimeoutDoesNotReplayThePost(): void
    {
        $service = $this->createServiceWithResponses([new MockResponse('', [
            'error' => 'Idle timeout reached',
        ])]);
        try {
            $this->invokeRequest($service, 'query');
            $this->fail('The timeout must propagate.');
        } catch (RuntimeException $exception) {
            $this->assertInstanceOf(TransportExceptionInterface::class, $exception->getPrevious());
        }
        $this->assertCount(1, $this->history);
        $this->assertSame('00:00:00', $this->clock->now()->format('H:i:s'));
    }

    /**
     * @return iterable<string, array{list<array<string, int|string>>, int}>
     */
    public static function provideFailures(): iterable
    {
        yield 'no connection' => [[[
            'error' => 'Connection refused',
        ]], 1];
        yield 'server error' => [[[
            'http_code' => 500,
        ]], 1];
        yield 'rate limit after all attempts' => [array_fill(0, 3, [
            'http_code' => 429,
        ]), 3];
        yield 'rejected query' => [[[
            'http_code' => 400,
        ]], 2];
    }

    /**
     * @param list<array<string, int|string>> $failures
     */
    #[DataProvider('provideFailures')]
    public function testUnavailableProviderIsRequestedAgainAfterThePause(array $failures, int $expectedRequests): void
    {
        $service = $this->createServiceWithResponses([
            ...array_map(static fn (array $info): MockResponse => new MockResponse('', $info), $failures),
            new MockResponse(self::COMPLETE_ANSWER),
            new MockResponse(self::COMPLETE_ANSWER),
        ]);

        foreach (['first', 'second'] as $query) {
            try {
                $this->invokeRequest($service, $query);
            } catch (RuntimeException) {
            }
        }

        $this->assertCount($expectedRequests, $this->history);

        $this->clock->sleep(ProviderPause::SECONDS + 1);

        $this->assertSame(self::COMPLETE_ROWS, $this->invokeRequest($service, 'third'));
    }

    public function testWaitingUserGetsOneShortAttempt(): void
    {
        $service = $this->createServiceWithResponses([new MockResponse('', [
            'http_code' => 504,
        ])]);

        try {
            $service->evaluate($this->getSportRunning(), $this->createRouteWithCoordinates(20), 5.0, isUserWaiting: true);
            $this->fail('The failure must be reported.');
        } catch (RuntimeException) {
            $this->assertCount(1, $this->history);
        }

        $options = $this->history[0]['options'];
        $this->assertEquals(OverpassClient::TIMEOUT_FOR_WAITING_USER, $options['timeout']);
        $this->assertEquals(OverpassClient::TIMEOUT_FOR_WAITING_USER, $options['max_duration']);
        $this->assertStringContainsString('[timeout:30]', (string) $options['body']);
    }

    public function testRequestReplacesExistingPipesThenConvertsTabsToPipes(): void
    {
        $service = $this->createServiceWithResponses([new MockResponse("a|b\tc\td\ncount\t")]);

        $this->assertSame("a/b|c|d\ncount|", $this->invokeRequest($service, 'payload'));
    }

    public function testRequestSendsPayloadAsRawBodyWithDataPrefix(): void
    {
        $service = $this->createServiceWithResponses([new MockResponse(self::COMPLETE_ANSWER)]);

        $this->invokeRequest($service, 'my-payload-content');

        $this->assertSame('POST', $this->history[0]['method']);
        $this->assertSame(self::API_URL, $this->history[0]['url']);
        $this->assertEquals(RouteNameEvalOsm::TIMEOUT, $this->history[0]['options']['timeout']);
        $this->assertSame('data=my-payload-content', $this->history[0]['options']['body']);
    }

    public function testRequestSendsUserAgentHeader(): void
    {
        $service = $this->createServiceWithResponses([new MockResponse(self::COMPLETE_ANSWER)]);

        $this->invokeRequest($service, 'payload');

        $headers = strtolower(implode("\n", $this->history[0]['options']['headers']));
        $this->assertMatchesRegularExpression('/user-agent: runalyze\/\d+\.\d+\.\d+ host-.+/', $headers);
    }

    public function testRequestIncludesProxyOptionWhenProxyIsConfigured(): void
    {
        $service = $this->createServiceWithResponses([new MockResponse(self::COMPLETE_ANSWER)], '127.0.0.1:8080');

        $this->invokeRequest($service, 'payload');

        $this->assertSame('127.0.0.1:8080', $this->history[0]['options']['proxy']);
    }

    public function testRequestOmitsProxyOptionWhenProxyIsEmpty(): void
    {
        $service = $this->createServiceWithResponses([new MockResponse(self::COMPLETE_ANSWER)]);

        $this->invokeRequest($service, 'payload');

        $this->assertEmpty($this->history[0]['options']['proxy'] ?? null);
    }

    public function testCreateOsmPayloadContainsTimeoutAndCsvHeader(): void
    {
        $service = $this->createService(new MockHttpClient());

        $payload = $this->invokeCreateOsmPayload($service, $this->createRouteWithCoordinates(20), 5.0);

        $this->assertStringStartsWith('[out:csv(', $payload);
        $this->assertStringContainsString('[timeout:180]', $payload);
    }

    public function testCreateOsmPayloadContainsWellFormedBoundingBox(): void
    {
        $service = $this->createService(new MockHttpClient());

        $payload = $this->invokeCreateOsmPayload($service, $this->createRouteWithCoordinates(20), 5.0);

        $this->assertMatchesRegularExpression('/\[bbox:-?\d+\.\d{6},-?\d+\.\d{6},-?\d+\.\d{6},-?\d+\.\d{6}\];/', $payload);
    }

    public function testCreateOsmPayloadUsesDefaultRadiusWhenWithinLimits(): void
    {
        $service = $this->createService(new MockHttpClient());

        $payload = $this->invokeCreateOsmPayload($service, $this->createRouteWithCoordinates(20), 5.0);

        $this->assertStringContainsString('around:20.00,', $payload);
    }

    public function testCreateOsmPayloadRecalculatesRadiusFromDistanceForLongRoutes(): void
    {
        $service = $this->createService(new MockHttpClient());

        $payload = $this->invokeCreateOsmPayload($service, $this->createRouteWithCoordinates(20), 15.0);

        $this->assertStringContainsString('around:25.00,', $payload);
    }

    public function testCreateOsmPayloadClampsRadiusToRadiusLimitForVeryLongRoutes(): void
    {
        $service = $this->createService(new MockHttpClient());

        $payload = $this->invokeCreateOsmPayload($service, $this->createRouteWithCoordinates(20), 30.0);

        $this->assertStringContainsString('around:40.00,', $payload);
    }

    public function testCreateOsmPayloadFiltersByTagBeforeTheDistanceCheck(): void
    {
        $service = $this->createService(new MockHttpClient());

        $payload = $this->invokeCreateOsmPayload($service, $this->createRouteWithCoordinates(20), 5.0);

        foreach (['node', 'way', 'relation'] as $type) {
            $candidates = strpos($payload, ')->.' . $type . '_candidates;');
            $distanceCheck = strpos($payload, $type . '.' . $type . '_candidates(around:');
            $this->assertIsInt($candidates);
            $this->assertIsInt($distanceCheck);
            $this->assertLessThan($distanceCheck, $candidates);
        }
        $this->assertSame(3, substr_count($payload, 'around:20.00,'));
        $this->assertStringContainsString('node["name"]["natural"~"peak|saddle"];', $payload);
        $this->assertStringEndsWith('.found out qt;.found out count;', $payload);
    }

    public function testSettlementsAreOnlySearchedInAWiderAreaWhenNothingIsFoundAtTheTrack(): void
    {
        $service = $this->createService(new MockHttpClient());

        $payload = $this->invokeCreateOsmPayload($service, $this->createRouteWithCoordinates(20), 5.0);

        $this->assertSame(1, substr_count($payload, 'around:250.00,'));
        $this->assertMatchesRegularExpression('/if\(found\.count\(nwr\)==0\)\{node\["name"\]\["place"~"[^"]+village[^"]+"\]\(around:250\.00,/', $payload);
    }

    public function testCreateOsmPayloadReducesAStraightTrackToItsEndPoints(): void
    {
        $service = $this->createService(new MockHttpClient());

        $payload = $this->invokeCreateOsmPayload($service, $this->createRouteWithCoordinates(20), 5.0);

        $this->assertStringContainsString('(around:20.00,47,11,47.0095,11.0095);', $payload);
    }

    public function testCreateOsmPayloadIgnoresPointsWithoutPosition(): void
    {
        $service = $this->createService(new MockHttpClient());
        $route = new Route();
        $route->setLatitudesAndLongitudes([0.0, 47.0, 0.0, 47.01, 0.0], [0.0, 11.0, 0.0, 11.01, 0.0]);
        $route->synchronizeMinMaxGeohashIfRequired();

        $payload = $this->invokeCreateOsmPayload($service, $route, 5.0);

        $this->assertStringContainsString('(around:20.00,47,11,47.01,11.01);', $payload);
    }
}
