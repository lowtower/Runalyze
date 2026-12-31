<?php

declare(strict_types=1);

namespace App\Tests\Component\Installation;

use App\Component\Installation\DataFileDownloader;
use App\Component\Installation\DisposableDomainGitSource;
use App\Services\Import\PlaceLookup;
use App\Services\Import\PolygonLookup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SQLite3;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Process\Process;
use ZipArchive;

final class DataFileDownloaderTest extends TestCase
{
    private const string DOMAIN_REVISION = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const string DOMAIN_LIST = "example.net\nmail.example.org\n";

    private const string DOMAIN_LICENSE = "Test license notice\n";

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/installation-data-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->directory . '/data/email');
        file_put_contents($this->directory . '/data/email/LICENSE-disposable-domains.txt', self::DOMAIN_LICENSE);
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

    public function testPlaceIndexIsBuiltOnceFromTheDownloadedArchive(): void
    {
        $client = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->assertSame('https://download.geonames.org/export/dump/cities500.zip', $url);

            return new MockResponse($this->placeArchive($this->placeLine('Berlin', 52.52437, 13.41053)));
        });
        $downloader = $this->downloader($client);

        $this->assertTrue($downloader->updatePlaceDatabase(new BufferedOutput()));
        $this->assertTrue($downloader->updatePlaceDatabase(new BufferedOutput()));
        $this->assertSame(1, $client->getRequestsCount());
        $this->assertSame('Berlin', new PlaceLookup($this->directory . '/data/places.sqlite')->findNearest(52.5, 13.4));
        $this->assertSame([], glob($this->directory . '/data/places.sqlite.download.*'));
    }

    public function testUnusablePlaceArchiveKeepsTheExistingFile(): void
    {
        $target = $this->directory . '/data/places.sqlite';
        file_put_contents($target, 'previous file');
        $client = new MockHttpClient([
            new MockResponse('no archive'),
            new MockResponse($this->placeArchive("Berlin\n")),
            new MockResponse($this->placeArchive('')),
        ]);

        $this->assertFalse($this->downloader($client)->updatePlaceDatabase(new BufferedOutput()));
        $this->assertSame('previous file', file_get_contents($target));
        $this->assertSame([], glob($target . '.download.*'));
    }

    private function placeArchive(string $content): string
    {
        $path = $this->directory . '/places.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('cities500.txt', $content);
        $zip->close();

        return (string) file_get_contents($path);
    }

    private function placeLine(string $name, float $latitude, float $longitude): string
    {
        return implode("\t", ['1', $name, $name, '', $latitude, $longitude, 'P', 'PPL', ...array_fill(0, 11, '')]) . "\n";
    }

    #[DataProvider('failedDownloads')]
    public function testInvalidOrFailedDownloadKeepsExistingDomains(string $body, int $status): void
    {
        $target = $this->directory . '/data/email/disposable-domains.txt';
        file_put_contents($target, "example.org\n");
        file_put_contents($this->directory . '/data/email/disposable-domains.source.json', 'previous source');
        $client = new MockHttpClient([
            ...$this->domainMetadata(),
            new MockResponse($body, [
                'http_code' => $status,
            ]),
            new MockResponse($body, [
                'http_code' => $status,
            ]),
            new MockResponse($body, [
                'http_code' => $status,
            ]),
        ]);
        $output = new BufferedOutput();

        $this->assertFalse($this->downloader($client)->updateDisposableDomains($output));
        $this->assertSame(5, $client->getRequestsCount());
        $this->assertSame("example.org\n", file_get_contents($target));
        $this->assertSame('previous source', file_get_contents($this->directory . '/data/email/disposable-domains.source.json'));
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
        yield ["different.net\nmail.example.org\n", 200];
    }

    public function testAlreadyCurrentDomainListDoesNotNeedAnotherDownload(): void
    {
        $target = $this->directory . '/data/email/disposable-domains.txt';
        file_put_contents($target, self::DOMAIN_LIST);
        $client = new MockHttpClient($this->domainMetadata());

        $this->assertTrue($this->downloader($client)->updateDisposableDomains(new BufferedOutput()));
        $this->assertSame(2, $client->getRequestsCount());
        $this->assertCurrentSource();
    }

    public function testServerDownloadLeavesTheReleaseListUnchanged(): void
    {
        $releaseList = $this->directory . '/data/email/disposable-domains.txt';
        file_put_contents($releaseList, "release.example\n");
        $client = new MockHttpClient([...$this->domainMetadata(), new MockResponse(self::DOMAIN_LIST)]);

        $this->assertTrue($this->downloader($client)->updateDisposableDomains(new BufferedOutput(), 'var/email'));
        $this->assertSame("release.example\n", file_get_contents($releaseList));
        $this->assertFileDoesNotExist($this->directory . '/data/email/disposable-domains.source.json');
        $this->assertSame(self::DOMAIN_LIST, file_get_contents($this->directory . '/var/email/disposable-domains.txt'));
        $this->assertFileExists($this->directory . '/var/email/disposable-domains.source.json');
    }

    public function testFollowsOnlyHttpsRedirects(): void
    {
        $responses = [
            ...$this->domainMetadata(),
            new MockResponse('', [
                'http_code' => 302,
                'response_headers' => ['location: http://example.org/insecure'],
            ]),
            new MockResponse('', [
                'http_code' => 302,
                'response_headers' => ['location: https://example.org/domains'],
            ]),
            new MockResponse(self::DOMAIN_LIST),
        ];
        $urls = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$urls, &$responses): MockResponse {
            $urls[] = $url;

            return array_shift($responses) ?? throw new \LogicException('Unexpected request');
        });

        $this->assertTrue($this->downloader($client)->updateDisposableDomains(new BufferedOutput()));
        $this->assertSame(5, $client->getRequestsCount());
        $this->assertSame('https://api.github.com/repos/disposable/disposable-email-domains/git/ref/heads/master', $urls[0]);
        $this->assertSame('https://api.github.com/repos/disposable/disposable-email-domains/contents?ref=' . self::DOMAIN_REVISION, $urls[1]);
        $this->assertSame('https://raw.githubusercontent.com/disposable/disposable-email-domains/' . self::DOMAIN_REVISION . '/domains.txt', $urls[2]);
        $this->assertSame($urls[2], $urls[3]);
        $this->assertSame('https://example.org/domains', $urls[4]);
        $this->assertSame(self::DOMAIN_LIST, file_get_contents($this->directory . '/data/email/disposable-domains.txt'));
        $this->assertCurrentSource();
    }

    #[DataProvider('apiRefusals')]
    public function testApiRefusalResolvesCurrentGitRevision(int $status, bool $changedLicense): void
    {
        $repository = $this->directory . '/upstream';
        new Filesystem()->mkdir($repository);
        new Process(['git', 'init', '-b', 'master', $repository])->mustRun();
        file_put_contents($repository . '/domains.txt', self::DOMAIN_LIST);
        file_put_contents($repository . '/LICENSE', $changedLicense ? 'Changed license' : self::DOMAIN_LICENSE);
        new Process(['git', '-C', $repository, 'add', '.'])->mustRun();
        new Process(['git', '-C', $repository, '-c', 'user.name=Test', '-c', 'user.email=test@example.org', 'commit', '-m', 'Fixture'])->mustRun();
        $revision = trim(new Process(['git', '-C', $repository, 'rev-parse', 'HEAD'])->mustRun()->getOutput());
        $target = $this->directory . '/data/email/disposable-domains.txt';
        file_put_contents($target, "original.org\n");
        $client = new MockHttpClient([
            new MockResponse('Unavailable', [
                'http_code' => $status,
            ]),
            new MockResponse(self::DOMAIN_LIST),
        ]);
        $downloader = new DataFileDownloader($client, new Filesystem(), new MockClock(), $this->directory, new DisposableDomainGitSource('file://' . $repository));
        $this->assertSame(! $changedLicense, $downloader->updateDisposableDomains(new BufferedOutput()));

        if ($changedLicense) {
            $this->assertSame("original.org\n", file_get_contents($target));
            $this->assertFileDoesNotExist($this->directory . '/data/email/disposable-domains.source.json');
            $this->assertSame(1, $client->getRequestsCount());
        } else {
            $this->assertSame(self::DOMAIN_LIST, file_get_contents($target));
            $source = json_decode(new Filesystem()->readFile($this->directory . '/data/email/disposable-domains.source.json'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame($revision, $source['revision']);
            $this->assertSame(hash('sha256', self::DOMAIN_LIST), $source['sha256']);
            $this->assertSame(2, $client->getRequestsCount());
        }
    }

    /**
     * @return iterable<array{int, bool}>
     */
    public static function apiRefusals(): iterable
    {
        yield [403, false];
        yield [429, false];
        yield [403, true];
    }

    public function testNotFoundDoesNotSwitchSource(): void
    {
        $client = new MockHttpClient([new MockResponse('Unavailable', [
            'http_code' => 404,
        ])]);
        $target = $this->directory . '/data/email/disposable-domains.txt';
        file_put_contents($target, "original.org\n");
        $this->assertFalse($this->downloader($client)->updateDisposableDomains(new BufferedOutput()));
        $this->assertSame("original.org\n", file_get_contents($target));
        $this->assertSame(1, $client->getRequestsCount());
    }

    public function testGitFailureDoesNotPublishStaleData(): void
    {
        $client = new MockHttpClient([
            new MockResponse('Unavailable', [
                'http_code' => 403,
            ])]);
        $target = $this->directory . '/data/email/disposable-domains.txt';
        file_put_contents($target, "original.org\n");
        $downloader = new DataFileDownloader($client, new Filesystem(), new MockClock(), $this->directory, new DisposableDomainGitSource('file://' . $this->directory . '/missing'));
        $this->assertFalse($downloader->updateDisposableDomains(new BufferedOutput()));
        $this->assertSame("original.org\n", file_get_contents($target));
        $this->assertFileDoesNotExist($this->directory . '/data/email/disposable-domains.source.json');
    }

    public function testChangedLicenseLeavesExistingDataAndSourceUntouched(): void
    {
        $target = $this->directory . '/data/email/disposable-domains.txt';
        $source = $this->directory . '/data/email/disposable-domains.source.json';
        file_put_contents($target, "original.org\n");
        file_put_contents($source, 'original');
        $client = new MockHttpClient($this->domainMetadata(license: 'new license'));

        $this->assertFalse($this->downloader($client)->updateDisposableDomains(new BufferedOutput()));
        $this->assertSame(2, $client->getRequestsCount());
        $this->assertSame("original.org\n", file_get_contents($target));
        $this->assertSame('original', file_get_contents($source));
    }

    public function testMalformedRevisionLeavesExistingDataUntouched(): void
    {
        $target = $this->directory . '/data/email/disposable-domains.txt';
        file_put_contents($target, "original.org\n");
        $client = new MockHttpClient([
            new JsonMockResponse([
                'object' => [
                    'sha' => '../master',
                ],
            ])]);

        $this->assertFalse($this->downloader($client)->updateDisposableDomains(new BufferedOutput()));
        $this->assertSame(1, $client->getRequestsCount());
        $this->assertSame("original.org\n", file_get_contents($target));
    }

    public function testInvalidUpstreamListEvenWithMatchingBlobIsRejected(): void
    {
        $invalid = "example.net\n<html>error</html>\n";
        $client = new MockHttpClient([
            ...$this->domainMetadata(domains: $invalid),
            new MockResponse($invalid),
            new MockResponse($invalid),
            new MockResponse($invalid),
        ]);

        $this->assertFalse($this->downloader($client)->updateDisposableDomains(new BufferedOutput()));
        $this->assertFileDoesNotExist($this->directory . '/data/email/disposable-domains.txt');
    }

    public function testMissingUpstreamDomainBlobKeepsPreviousSnapshot(): void
    {
        $target = $this->directory . '/data/email/disposable-domains.txt';
        $source = $this->directory . '/data/email/disposable-domains.source.json';
        file_put_contents($target, "original.org\n");
        file_put_contents($source, 'original');
        $client = new MockHttpClient([
            $this->domainMetadata()[0],
            new JsonMockResponse([]),
        ]);
        $output = new BufferedOutput();

        $this->assertFalse($this->downloader($client)->updateDisposableDomains($output));
        $this->assertSame(2, $client->getRequestsCount());
        $this->assertSame("original.org\n", file_get_contents($target));
        $this->assertSame('original', file_get_contents($source));
        $this->assertStringContainsString('Missing upstream blob for domains.txt', $output->fetch());
    }

    public function testEmptyUpstreamListEvenWithMatchingBlobIsRejected(): void
    {
        $target = $this->directory . '/data/email/disposable-domains.txt';
        file_put_contents($target, "original.org\n");
        $client = new MockHttpClient([
            ...$this->domainMetadata(domains: ''),
            new MockResponse(''),
            new MockResponse(''),
            new MockResponse(''),
        ]);

        $this->assertFalse($this->downloader($client)->updateDisposableDomains(new BufferedOutput()));
        $this->assertSame(5, $client->getRequestsCount());
        $this->assertSame("original.org\n", file_get_contents($target));
        $this->assertFileDoesNotExist($this->directory . '/data/email/disposable-domains.source.json');
    }

    public function testDisappearingDomainListDoesNotPublishSourceRecord(): void
    {
        $target = $this->directory . '/data/email/disposable-domains.txt';
        $source = $this->directory . '/data/email/disposable-domains.source.json';
        file_put_contents($source, 'previous source');
        $client = new MockHttpClient([
            ...$this->domainMetadata(),
            new MockResponse(self::DOMAIN_LIST),
        ]);
        // Simulate another process removing the validated file before its checksum is recorded.
        $output = new class($target) extends BufferedOutput {
            public function __construct(
                private readonly string $target
            ) {
                parent::__construct();
            }

            protected function doWrite(string $message, bool $newline): void
            {
                parent::doWrite($message, $newline);
                if ($message === 'Updated data/email/disposable-domains.txt') {
                    new Filesystem()->remove($this->target);
                }
            }
        };

        $this->assertFalse($this->downloader($client)->updateDisposableDomains($output));
        $this->assertFileDoesNotExist($target);
        $this->assertSame('previous source', file_get_contents($source));
        $this->assertStringContainsString('Could not record the disposable-domain checksum', $output->fetch());
    }

    public function testDownloadTemporaryFileFailureKeepsPreviousSnapshot(): void
    {
        $target = $this->directory . '/data/email/disposable-domains.txt';
        $source = $this->directory . '/data/email/disposable-domains.source.json';
        file_put_contents($target, "original.org\n");
        file_put_contents($source, 'previous source');
        $client = new MockHttpClient($this->domainMetadata());
        $filesystem = $this->createPartialMock(Filesystem::class, ['tempnam']);
        $filesystem->expects($this->once())->method('tempnam')->willThrowException(new IOException('Cannot create a temporary file.'));
        $downloader = new DataFileDownloader($client, $filesystem, new MockClock(), $this->directory);
        $output = new BufferedOutput();

        $this->assertFalse($downloader->updateDisposableDomains($output));
        $this->assertSame(2, $client->getRequestsCount());
        $this->assertSame("original.org\n", file_get_contents($target));
        $this->assertSame('previous source', file_get_contents($source));
        $this->assertStringContainsString('left unchanged', $output->fetch());
    }

    public function testSourceRecordWriteFailureKeepsValidatedData(): void
    {
        $target = $this->directory . '/data/email/disposable-domains.txt';
        $source = $this->directory . '/data/email/disposable-domains.source.json';
        new Filesystem()->mkdir($source);
        file_put_contents($source . '/sentinel', 'do not overwrite');
        file_put_contents($target, self::DOMAIN_LIST);
        $client = new MockHttpClient($this->domainMetadata());
        $output = new BufferedOutput();

        $this->assertFalse($this->downloader($client)->updateDisposableDomains($output));
        $this->assertSame(2, $client->getRequestsCount());
        $this->assertSame(self::DOMAIN_LIST, file_get_contents($target));
        $this->assertSame('do not overwrite', file_get_contents($source . '/sentinel'));
        $this->assertStringContainsString('source record could not be written', $output->fetch());
    }

    public function testBundledDomainSourceMatchesData(): void
    {
        $root = dirname(__DIR__, 3) . '/data/email/';
        $source = json_decode(new Filesystem()->readFile($root . 'disposable-domains.source.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($source);
        $this->assertSame(hash_file('sha256', $root . 'disposable-domains.txt'), $source['sha256']);
        $this->assertSame($this->blobSha(new Filesystem()->readFile($root . 'LICENSE-disposable-domains.txt')), $source['license_blob']);
    }

    /**
     * @return list<MockResponse>
     */
    private function domainMetadata(string $domains = self::DOMAIN_LIST, string $license = self::DOMAIN_LICENSE): array
    {
        return [
            new JsonMockResponse([
                'object' => [
                    'sha' => self::DOMAIN_REVISION,
                ],
            ]),
            new JsonMockResponse([
                [
                    'name' => 'domains.txt',
                    'type' => 'file',
                    'sha' => $this->blobSha($domains),
                ],
                [
                    'name' => 'LICENSE',
                    'type' => 'file',
                    'sha' => $this->blobSha($license),
                ],
            ]),
        ];
    }

    private function blobSha(string $contents): string
    {
        return sha1('blob ' . strlen($contents) . "\0" . $contents);
    }

    private function assertCurrentSource(): void
    {
        $source = json_decode(new Filesystem()->readFile($this->directory . '/data/email/disposable-domains.source.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([
            'repository' => 'disposable/disposable-email-domains',
            'revision' => self::DOMAIN_REVISION,
            'sha256' => hash('sha256', self::DOMAIN_LIST),
            'license_blob' => $this->blobSha(self::DOMAIN_LICENSE),
        ], $source);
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
