<?php

declare(strict_types=1);

namespace App\Component\Installation;

use App\Services\Import\PolygonLookup;
use Closure;
use RuntimeException;
use SQLite3;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class DataFileDownloader
{
    private const string DISPOSABLE_DOMAINS_REVISION = 'd9061a985d51fe0d38c9d3d3c984899d9c057551';

    private const string DISPOSABLE_DOMAINS_SHA256 = 'c9e982f1bc75c5944aaec076ea8491d356f4c6b069b30741747314988c435549';

    public function __construct(
        private HttpClientInterface $client,
        private Filesystem $filesystem,
        private ClockInterface $clock,
        #[Autowire(param: 'kernel.project_dir')]
        private string $projectDirectory,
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

    private function buildTimezoneDatabase(string $archive): bool
    {
        // The builder verifies the pinned SHA-256 before opening the ZIP.
        $process = new Process(['python3', '-I', __DIR__ . '/../../../tools/timezone/build.py', $archive, $archive]);
        $process->setTimeout(240);

        return $process->run() === 0 && $this->validTimezoneDatabase($archive);
    }

    public function updateDisposableDomains(OutputInterface $output): bool
    {
        $target = 'data/email/disposable-domains.txt';
        if ($this->validDomainList($this->projectDirectory . '/' . $target)) {
            $output->writeln('Using existing validated ' . $target);

            return true;
        }

        $url = 'https://raw.githubusercontent.com/disposable/disposable-email-domains/' . self::DISPOSABLE_DOMAINS_REVISION . '/domains.txt';

        return $this->download($target, $url, $this->validDomainList(...), $output);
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
        return is_file($path) && @hash_file('sha256', $path) === self::DISPOSABLE_DOMAINS_SHA256;
    }
}
