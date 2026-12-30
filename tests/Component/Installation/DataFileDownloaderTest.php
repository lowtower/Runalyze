<?php

declare(strict_types=1);

namespace App\Tests\Component\Installation;

use App\Component\Installation\DataFileDownloader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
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

    #[Group('dependsOnTimezoneDatabase')]
    public function testCurrentDatabaseWorksOffline(): void
    {
        $client = new MockHttpClient();
        $downloader = new DataFileDownloader($client, new Filesystem(), new MockClock(), dirname(__DIR__, 3));
        $this->assertTrue($downloader->updateTimezoneDatabase(new BufferedOutput()));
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
    }

    public function testFollowsOnlyHttpsRedirects(): void
    {
        $responses = [
            new MockResponse('', [
                'http_code' => 302,
                'response_headers' => ['location: http://example.org/insecure'],
            ]),
            new MockResponse('', [
                'http_code' => 302,
                'response_headers' => ['location: https://example.org/domains'],
            ]),
            new MockResponse("example.net\r\nmail.example.org\n"),
        ];
        $urls = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$urls, &$responses): MockResponse {
            $urls[] = $url;

            return array_shift($responses) ?? throw new \LogicException('Unexpected request');
        });

        $this->assertTrue($this->downloader($client)->updateDisposableDomains(new BufferedOutput()));
        $this->assertSame(3, $client->getRequestsCount());
        $this->assertSame($urls[0], $urls[1]);
        $this->assertSame('https://example.org/domains', $urls[2]);
        $this->assertSame("example.net\r\nmail.example.org\n", file_get_contents($this->directory . '/data/email/disposable-domains.txt'));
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
