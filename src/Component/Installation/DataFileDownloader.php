<?php

declare(strict_types=1);

namespace App\Component\Installation;

use App\Services\Import\PlaceLookup;
use App\Services\Import\PolygonLookup;
use Closure;
use RuntimeException;
use SQLite3;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class DataFileDownloader
{
    private const string DOMAIN_SOURCE = 'disposable/disposable-email-domains';

    private const string PLACES_URL = 'https://download.geonames.org/export/dump/cities500.zip';

    private const string DOMAIN_API = 'https://api.github.com/repos/' . self::DOMAIN_SOURCE;

    public function __construct(
        private HttpClientInterface $client,
        private Filesystem $filesystem,
        private ClockInterface $clock,
        #[Autowire(param: 'kernel.project_dir')]
        private string $projectDirectory,
        private DisposableDomainGitSource $gitDomainSource = new DisposableDomainGitSource(),
    ) {}

    public function updateTimezoneDatabase(OutputInterface $output): bool
    {
        $path = $this->projectDirectory . '/data/timezone.sqlite';
        if ($this->validTimezoneDatabase($path)) {
            $output->writeln('Using existing validated data/timezone.sqlite');

            return true;
        }

        $url = 'https://github.com/evansiroky/timezone-boundary-builder/releases/download/' . PolygonLookup::RELEASE . '/timezones.geojson.zip';

        return $this->download('data/timezone.sqlite', $url, $this->buildTimezoneDatabase(...), $output);
    }

    public function updatePlaceDatabase(OutputInterface $output): bool
    {
        if ($this->validPlaceDatabase($this->projectDirectory . '/data/places.sqlite')) {
            $output->writeln('Using existing validated data/places.sqlite');

            return true;
        }

        return $this->download('data/places.sqlite', self::PLACES_URL, $this->buildPlaceDatabase(...), $output);
    }

    private function buildPlaceDatabase(string $archive): bool
    {
        $index = $archive . '.index';
        try {
            new PlaceIndexBuilder()->build($archive, $index);
            $this->filesystem->rename($index, $archive, true);
        } finally {
            $this->filesystem->remove($index);
        }

        return $this->validPlaceDatabase($archive);
    }

    private function validPlaceDatabase(string $path): bool
    {
        return is_file($path) && new PlaceLookup($path)->isAvailable();
    }

    private function buildTimezoneDatabase(string $archive): bool
    {
        // The builder verifies the pinned SHA-256 before opening the ZIP.
        $process = new Process(['python3', '-I', __DIR__ . '/../../../tools/timezone/build.py', $archive, $archive]);
        $process->setTimeout(240);

        return $process->run() === 0 && $this->validTimezoneDatabase($archive);
    }

    public function updateDisposableDomains(OutputInterface $output, string $directory = 'data/email'): bool
    {
        $target = $directory . '/disposable-domains.txt';
        $path = $this->projectDirectory . '/' . $target;
        try {
            try {
                $reference = $this->fetchDomainMetadata(self::DOMAIN_API . '/git/ref/heads/master');
                $object = $reference['object'] ?? null;
                $revision = $this->validatedDomainRevision(is_array($object) ? $object['sha'] ?? null : null);
                $files = $this->fetchDomainMetadata(self::DOMAIN_API . '/contents?ref=' . $revision);
            } catch (HttpExceptionInterface $exception) {
                if (! in_array($exception->getResponse()->getStatusCode(), [403, 429], true)) {
                    throw $exception;
                }
                $output->writeln('GitHub API unavailable; resolving the current upstream revision through Git.');
                [$revision, $files] = $this->gitDomainSource->resolve();
                $revision = $this->validatedDomainRevision($revision);
            }
            $domains = $this->domainSourceBlob($files, 'domains.txt');
            $license = $this->domainSourceBlob($files, 'LICENSE');
            if ($this->gitBlobSha($this->projectDirectory . '/data/email/LICENSE-disposable-domains.txt') !== $license) {
                throw new RuntimeException('The upstream license has changed or the local notice is missing.');
            }
        } catch (RuntimeException|ExceptionInterface $exception) {
            $output->writeln('Could not resolve the disposable-domain source: ' . $exception->getMessage() . ' Existing files were left unchanged.');

            return false;
        }

        $validate = fn (string $file): bool => $this->gitBlobSha($file) === $domains && $this->validDomainList($file);
        if (! $validate($path)) {
            $url = 'https://raw.githubusercontent.com/' . self::DOMAIN_SOURCE . '/' . $revision . '/domains.txt';
            if (! $this->download($target, $url, $validate, $output)) {
                return false;
            }
        }

        $checksum = @hash_file('sha256', $path);
        if ($checksum === false) {
            $output->writeln('Could not record the disposable-domain checksum.');

            return false;
        }
        try {
            $this->filesystem->dumpFile($this->projectDirectory . '/' . $directory . '/disposable-domains.source.json', json_encode([
                'repository' => self::DOMAIN_SOURCE,
                'revision' => $revision,
                'sha256' => $checksum,
                'license_blob' => $license,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
        } catch (RuntimeException) {
            $output->writeln('The validated domain list is available, but its source record could not be written.');

            return false;
        }
        $output->writeln('Disposable domains: ' . $revision . ' (SHA-256 ' . $checksum . ')');

        return true;
    }

    private function validatedDomainRevision(mixed $revision): string
    {
        if (! is_string($revision) || preg_match('/^[a-f0-9]{40}$/D', $revision) !== 1) {
            throw new RuntimeException('Invalid upstream revision.');
        }

        return $revision;
    }

    /**
     * @return array<mixed>
     */
    private function fetchDomainMetadata(string $url): array
    {
        return $this->client->request('GET', $url, [
            'headers' => [
                'Accept' => 'application/vnd.github+json',
                'User-Agent' => 'Runalyze',
            ],
            'max_redirects' => 0,
            'timeout' => 15.0,
            'max_duration' => 15.0,
        ])->toArray();
    }

    /**
     * @param array<mixed> $files
     */
    private function domainSourceBlob(array $files, string $name): string
    {
        foreach ($files as $file) {
            if (is_array($file) && ($file['name'] ?? null) === $name && ($file['type'] ?? null) === 'file') {
                $sha = $file['sha'] ?? null;
                if (is_string($sha) && preg_match('/^[a-f0-9]{40}$/D', $sha) === 1) {
                    return $sha;
                }
            }
        }

        throw new RuntimeException('Missing upstream blob for ' . $name . '.');
    }

    private function gitBlobSha(string $path): ?string
    {
        $contents = @file_get_contents($path);

        return $contents === false ? null : sha1('blob ' . strlen($contents) . "\0" . $contents);
    }

    /**
     * @param Closure(string): bool $validate
     */
    private function download(string $target, string $url, Closure $validate, OutputInterface $output): bool
    {
        $path = $this->projectDirectory . '/' . $target;
        $directory = dirname($path);
        $temporary = null;
        try {
            $this->filesystem->mkdir($directory);
            $temporary = $this->filesystem->tempnam($directory, basename($path) . '.download.', '.tmp');
            for ($attempt = 1; $attempt <= 3; ++$attempt) {
                try {
                    $this->fetch($url, $temporary);
                    if ($validate($temporary)) {
                        $this->filesystem->chmod($temporary, 0644);
                        $this->filesystem->rename($temporary, $path, true);
                        $output->writeln('Updated ' . $target);

                        return true;
                    }
                } catch (RuntimeException|TransportExceptionInterface) {
                    // Do not publish a partial response.
                }
                $output->writeln(sprintf('Download or validation failed for %s (attempt %d/3).', $target, $attempt));
                if ($attempt < 3) {
                    $this->clock->sleep(5);
                }
            }
        } catch (RuntimeException) {
            // The previous file is still in place.
        } finally {
            if ($temporary !== null) {
                $this->filesystem->remove($temporary);
            }
        }

        $output->writeln('Could not update ' . $target . '; any existing file was left unchanged.');

        return false;
    }

    private function fetch(string $url, string $temporary): void
    {
        $deadline = microtime(true) + 300.0;
        for ($redirect = 0; $redirect <= 10; ++$redirect) {
            $remaining = $deadline - microtime(true);
            if (! str_starts_with($url, 'https://') || $remaining <= 0) {
                break;
            }
            $response = $this->client->request('GET', $url, [
                'max_redirects' => 0,
                'timeout' => $remaining,
                'max_connect_duration' => min(15.0, $remaining),
                'max_duration' => $remaining,
                'buffer' => false,
            ]);
            $status = $response->getStatusCode();
            if ($status === 200) {
                $stream = @fopen($temporary, 'wb');
                if ($stream === false) {
                    throw new RuntimeException('Could not write the download.');
                }
                try {
                    foreach ($this->client->stream($response) as $chunk) {
                        $content = $chunk->getContent();
                        if (@fwrite($stream, $content) !== strlen($content)) {
                            throw new RuntimeException('Could not write the download.');
                        }
                    }
                } finally {
                    fclose($stream);
                }

                return;
            }

            $next = $response->getInfo('redirect_url');
            $response->cancel();
            if ($status < 300 || $status >= 400 || ! is_string($next)) {
                break;
            }
            $url = $next;
        }

        throw new RuntimeException('Could not download the file over HTTPS.');
    }

    private function validTimezoneDatabase(string $path): bool
    {
        clearstatcache(true, $path);
        if (! is_file($path) || filesize($path) === 0) {
            return false;
        }
        try {
            $database = new SQLite3($path, SQLITE3_OPEN_READONLY);
            $database->enableExceptions(true);
            try {
                $lookup = new PolygonLookup($database);

                return $database->querySingle('PRAGMA quick_check;') === 'ok'
                    && $lookup->zones(13.41, 52.52) === ['Europe/Berlin'];
            } finally {
                $database->close();
            }
        } catch (\Exception) {
            return false;
        }
    }

    private function validDomainList(string $path): bool
    {
        $list = @file_get_contents($path);
        if ($list === false || $list === '') {
            return false;
        }
        return array_all(explode("\n", rtrim($list, "\r\n")), static fn (string $domain): bool => preg_match('/^[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)+\r?$/D', $domain) === 1);
    }
}
