<?php

declare(strict_types=1);

use App\Component\Installation\DataFileDownloader;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\HttpClient;

require __DIR__ . '/../vendor/autoload.php';

$output = new ConsoleOutput();
$downloader = new DataFileDownloader(HttpClient::create(), new Filesystem(), new NativeClock(), dirname(__DIR__));
$success = match ($argv[1] ?? null) {
    'timezone' => $downloader->updateTimezoneDatabase($output),
    'places' => $downloader->updatePlaceDatabase($output),
    'disposable-domains' => $downloader->updateDisposableDomains($output),
    'server-disposable-domains' => $downloader->updateDisposableDomains($output, 'var/email'),
    default => false,
};
if (! $success && ! in_array($argv[1] ?? null, ['timezone', 'places', 'disposable-domains', 'server-disposable-domains'], true)) {
    $output->getErrorOutput()->writeln('Select timezone, places, disposable-domains or server-disposable-domains.');
}
exit($success ? 0 : 1);
