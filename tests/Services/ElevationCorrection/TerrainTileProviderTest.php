<?php

declare(strict_types=1);

namespace App\Tests\Services\ElevationCorrection;

use App\Services\ElevationCorrection\Exception\InvalidResponseException;
use App\Services\ElevationCorrection\Exception\NoResponseException;
use App\Services\ElevationCorrection\Exception\StrategyException;
use App\Services\ElevationCorrection\Exception\TileNotAvailableException;
use App\Services\ElevationCorrection\TerrainTileProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tito10047\HgtReader\Coordinate;
use Tito10047\HgtReader\Resolution;

#[Group('default')]
final class TerrainTileProviderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/runalyze-terrain-tiles-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    private function provider(MockHttpClient $httpClient, bool $downloadIsEnabled = true): TerrainTileProvider
    {
        return new TerrainTileProvider($this->directory, 'https://example.org/skadi/', $downloadIsEnabled, $httpClient, new Filesystem());
    }

    private static function tile(int $elevation): string
    {
        return str_repeat(pack('n', $elevation), Resolution::Arc1->getMeasurementsPerDegree() ** 2);
    }

    public function testMissingTileIsDownloadedOnceAndKept(): void
    {
        $requestedUrls = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url) use (&$requestedUrls): MockResponse {
            $requestedUrls[] = $method . ' ' . $url;

            return new MockResponse((string) gzencode(self::tile(239), 1));
        });
        $coordinate = new Coordinate(-33.87, -70.5);

        $this->assertSame(239, $this->provider($httpClient)->getTileSource($coordinate)->readElevationAt(0));
        $this->assertSame(239, $this->provider($httpClient)->getTileSource($coordinate)->readElevationAt(0));

        $this->assertSame(['GET https://example.org/skadi/S34/S34W071.hgt.gz'], $requestedUrls);
        $this->assertFileExists($this->directory . '/S34W071.hgt');
    }

    public function testStoredTileIsUsedWhenDownloadsAreDisabled(): void
    {
        new Filesystem()->dumpFile($this->directory . '/N49E007.hgt', self::tile(239));
        $httpClient = new MockHttpClient();

        $source = $this->provider($httpClient, false)->getTileSource(new Coordinate(49.44, 7.76));

        $this->assertSame(239, $source->readElevationAt(0));
        $this->assertSame(0, $httpClient->getRequestsCount());
    }

    public function testMissingTileIsNotRequestedWhenDownloadsAreDisabled(): void
    {
        $httpClient = new MockHttpClient();

        try {
            $this->provider($httpClient, false)->getTileSource(new Coordinate(49.44, 7.76));
            $this->fail('A missing tile must not be available.');
        } catch (TileNotAvailableException) {
            $this->assertSame(0, $httpClient->getRequestsCount());
        }
    }

    /**
     * @return iterable<string, array{MockResponse, class-string<StrategyException>}>
     */
    public static function provideFailedDownloads(): iterable
    {
        yield 'unknown tile' => [new MockResponse('', [
            'http_code' => 404,
        ]), TileNotAvailableException::class];
        yield 'server error' => [new MockResponse('', [
            'http_code' => 503,
        ]), NoResponseException::class];
        yield 'connection error' => [new MockResponse('', [
            'error' => 'Connection refused',
        ]), NoResponseException::class];
        yield 'no archive' => [new MockResponse('<html></html>'), InvalidResponseException::class];
        yield 'incomplete archive' => [new MockResponse(substr((string) gzencode(self::tile(239), 1), 0, -100)), InvalidResponseException::class];
        yield 'tile with another resolution' => [new MockResponse((string) gzencode('too small')), InvalidResponseException::class];
        yield 'tile that is too large' => [new MockResponse((string) gzencode(self::tile(239) . 'x', 1)), InvalidResponseException::class];
    }

    /**
     * @param class-string<StrategyException> $expectedException
     */
    #[DataProvider('provideFailedDownloads')]
    public function testFailedDownloadStoresNothing(MockResponse $response, string $expectedException): void
    {
        try {
            $this->provider(new MockHttpClient($response))->getTileSource(new Coordinate(49.44, 7.76));
            $this->fail('A failed download must not return a tile.');
        } catch (StrategyException $exception) {
            $thrownException = $exception::class;
            $this->assertSame($expectedException, $thrownException);
            $this->assertDirectoryDoesNotExist($this->directory);
        }
    }
}
