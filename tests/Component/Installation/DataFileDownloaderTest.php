<?php

declare(strict_types=1);

namespace App\Tests\Component\Installation;

use App\Component\Installation\DataFileDownloader;
use App\Services\Import\PolygonLookup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SQLite3;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DataFileDownloaderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/installation-data-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->directory . '/data/email');
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testUnverifiedDownloadsLeaveTheLegacyDatabaseUntouched(): void
    {
        $legacy = $this->sqliteFixture('CREATE TABLE tz_world (tzid TEXT, geometry BLOB)');
        $target = $this->directory . '/data/timezone.sqlite';
        file_put_contents($target, $legacy);
        $client = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->assertSame('https://github.com/evansiroky/timezone-boundary-builder/releases/download/2026f/timezones.geojson.zip', $url);

            return new MockResponse('untrusted archive');
        });

        $this->assertFalse($this->downloader($client)->updateTimezoneDatabase(new BufferedOutput()));
        $this->assertSame($legacy, file_get_contents($target));
        $this->assertSame(3, $client->getRequestsCount());
        $this->assertSame([], glob($target . '.download.*'));
    }

    public function testCurrentDatabaseWorksOffline(): void
    {
        $database = new SQLite3($this->directory . '/data/timezone.sqlite');
        $database->exec('CREATE TABLE source(sha256 TEXT)');
        $database->exec("INSERT INTO source VALUES ('" . PolygonLookup::DIGEST . "')");
        $database->exec('CREATE TABLE edges(id INTEGER PRIMARY KEY, polygon INTEGER, tzid TEXT, points BLOB)');
        $database->exec('CREATE VIRTUAL TABLE bounds USING rtree(id, west, east, south, north)');
        $database->exec('INSERT INTO bounds VALUES (1, 13, 14, 52, 53)');
        $block = bin2hex(pack('V*', 194000000, 232000000, 194000000, 233000000));
        $database->exec("INSERT INTO edges VALUES (1, 1, 'Europe/Berlin', X'{$block}')");
        $database->close();
        $client = new MockHttpClient();
        $this->assertTrue($this->downloader($client)->updateTimezoneDatabase(new BufferedOutput()));
        $this->assertSame(0, $client->getRequestsCount());
    }

    #[DataProvider('failedDownloads')]
    public function testInvalidOrFailedDownloadKeepsExistingDomains(string $body, int $status): void
    {
        $target = $this->directory . '/data/email/disposable-domains.txt';
        file_put_contents($target, "example.org\n");
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse($body, [
            'http_code' => $status,
        ]));
        $output = new BufferedOutput();

        $this->assertFalse($this->downloader($client)->updateDisposableDomains($output));
        $this->assertSame(3, $client->getRequestsCount());
        $this->assertSame("example.org\n", file_get_contents($target));
        $this->assertStringContainsString('left unchanged', $output->fetch());
        $this->assertSame([], glob($target . '.download.*'));
    }

    /**
     * @return iterable<array{string, int}>
     */
    public static function failedDownloads(): iterable
    {
        yield ['<html>error</html>', 200];
        yield ['example.net', 503];
        yield ['', 200];
        yield ["example.net\nmail.example.org\n", 200];
    }

    public function testPinnedDomainListWorksOffline(): void
    {
        $target = $this->directory . '/data/email/disposable-domains.txt';
        file_put_contents($target, $this->pinnedDomains());
        $client = new MockHttpClient();

        $this->assertTrue($this->downloader($client)->updateDisposableDomains(new BufferedOutput()));
        $this->assertSame(0, $client->getRequestsCount());
    }

    public function testFollowsOnlyHttpsRedirects(): void
    {
        $domains = $this->pinnedDomains();
        $responses = [
            new MockResponse('', [
                'http_code' => 302,
                'response_headers' => ['location: http://example.org/insecure'],
            ]),
            new MockResponse('', [
                'http_code' => 302,
                'response_headers' => ['location: https://example.org/domains'],
            ]),
            new MockResponse($domains),
        ];
        $urls = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$urls, &$responses): MockResponse {
            $urls[] = $url;

            return array_shift($responses) ?? throw new \LogicException('Unexpected request');
        });

        $this->assertTrue($this->downloader($client)->updateDisposableDomains(new BufferedOutput()));
        $this->assertSame(3, $client->getRequestsCount());
        $this->assertSame('https://raw.githubusercontent.com/disposable/disposable-email-domains/d9061a985d51fe0d38c9d3d3c984899d9c057551/domains.txt', $urls[0]);
        $this->assertSame($urls[0], $urls[1]);
        $this->assertSame('https://example.org/domains', $urls[2]);
        $this->assertSame($domains, file_get_contents($this->directory . '/data/email/disposable-domains.txt'));
    }

    private function pinnedDomains(): string
    {
        return new Filesystem()->readFile(dirname(__DIR__, 3) . '/data/email/disposable-domains.txt');
    }

    private function downloader(MockHttpClient $client): DataFileDownloader
    {
        return new DataFileDownloader($client, new Filesystem(), new MockClock(), $this->directory);
    }

    private function sqliteFixture(string $sql): string
    {
        $path = $this->directory . '/fixture.sqlite';
        $database = new SQLite3($path);
        $database->exec($sql);
        $database->close();
        $contents = (string) file_get_contents($path);
        unlink($path);

        return $contents;
    }
}
