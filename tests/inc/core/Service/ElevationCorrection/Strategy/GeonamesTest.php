<?php

declare(strict_types=1);

namespace Runalyze\Tests\Service\ElevationCorrection\Strategy;

use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Service\ElevationCorrection\Exception\NoResponseException;
use Runalyze\Service\ElevationCorrection\Strategy\Geonames;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GeonamesTest extends \PHPUnit\Framework\TestCase
{
    public function testEmptyResponse(): void
    {
        $geonames = new Geonames('foobar', new MockHttpClient([
            new MockResponse(''),
        ]));

        $this->assertNull($geonames->loadAltitudeData([49.444], [7.769]));
    }

    public function testHttpErrorIsStoredAsLastException(): void
    {
        $geonames = new Geonames('foobar', new MockHttpClient([
            new MockResponse('', [
                'http_code' => 503,
            ]),
        ]));

        $this->assertNull($geonames->loadAltitudeData([49.444], [7.769]));
        $this->assertInstanceOf(NoResponseException::class, $geonames->getLastException());
    }

    public function testTransportErrorIsStoredAsLastException(): void
    {
        $geonames = new Geonames('foobar', new MockHttpClient([
            new MockResponse('', [
                'error' => 'Connection refused',
            ]),
        ]));

        $this->assertNull($geonames->loadAltitudeData([49.444], [7.769]));
        $this->assertInstanceOf(NoResponseException::class, $geonames->getLastException());
    }

    public function testLimitExceededResponse(): void
    {
        $geonames = new Geonames('foobar', new MockHttpClient([
            new MockResponse('{"status":{"message":"the daily limit of 30000 credits for demo has been exceeded. Please use an application specific account. Do not use the demo account for your application.","value":18}}'),
        ]));

        $this->assertNull($geonames->loadAltitudeData([49.444], [7.769]));
    }

    /**
     * @see https://secure.geonames.org/srtm3JSON?lats=50.01,51.01&lngs=10.2,11.2&username=demo
     */
    public function testSimpleResponse(): void
    {
        $geonames = new Geonames('foobar', new MockHttpClient([
            new MockResponse('{"geonames":[{"srtm3":206,"lng":"10.2","lat":"50.01"},{"srtm3":239,"lng":"11.2","lat":"51.01"}],"numDistinctTiles":"2","credits":"0.44000000000000006","numDistinctPositions":"2"}'),
        ]));
        $geonames->setPointsToGroup(1);

        $this->assertEquals([206, 239], $geonames->loadAltitudeData([50.01, 51.01], [10.2, 11.2]));
    }

    public function testUnknownElevationsAreGuessedFromNeighbours(): void
    {
        $geonames = new Geonames('foobar', new MockHttpClient([
            new MockResponse('{"geonames":[{"srtm3":237},{"srtm3":-32768},{"srtm3":264}]}'),
        ]));
        $geonames->setPointsToGroup(1);

        $this->assertSame([237, 237, 264], $geonames->loadAltitudeData([49.445, 0.0, 49.45], [7.765, 0.0, 7.77]));
    }

    public function testCredentialsAndCoordinatesAreSentEncrypted(): void
    {
        $response = new MockResponse('{"geonames":[{"srtm3":206}]}');

        new Geonames('foobar', new MockHttpClient($response))->loadAltitudeData([50.01], [10.2]);

        $this->assertStringStartsWith('https://secure.geonames.org/', $response->getRequestUrl());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnusableResponses(): iterable
    {
        yield 'fewer elevations than requested' => ['{"geonames":[{"srtm3":237}]}'];
        yield 'more elevations than requested' => ['{"geonames":[{"srtm3":237},{"srtm3":238},{"srtm3":239}]}'];
        yield 'text instead of elevations' => ['{"geonames":"foo"}'];
        yield 'only unknown elevations' => ['{"geonames":[{"srtm3":-32768},{"srtm3":-32768}]}'];
        yield 'no numbers' => ['{"geonames":["foo",{"srtm3":[]}]}'];
        yield 'impossible elevations' => ['{"geonames":[{"srtm3":99999},{"srtm3":1e300}]}'];
        yield 'error without text' => ['{"status":{"message":["limit"],"value":18}}'];
        yield 'error without details' => ['{"status":"error"}'];
    }

    #[DataProvider('provideUnusableResponses')]
    public function testUnusableResponsesReturnNoElevations(string $response): void
    {
        $geonames = new Geonames('foobar', new MockHttpClient(new MockResponse($response)));
        $geonames->setPointsToGroup(1);

        $this->assertNull($geonames->loadAltitudeData([49.445, 49.45], [7.765, 7.77]));
    }

    public function testInvalidElevationsAreGuessedFromNeighbours(): void
    {
        $geonames = new Geonames('foobar', new MockHttpClient(new MockResponse('{"geonames":[{"srtm3":"237"},{},{"srtm3":99999}]}')));
        $geonames->setPointsToGroup(1);

        $this->assertSame([237, 237, 237], $geonames->loadAltitudeData([49.44, 49.445, 49.45], [7.76, 7.765, 7.77]));
    }
}
