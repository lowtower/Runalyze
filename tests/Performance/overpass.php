<?php

declare(strict_types=1);

use App\Services\OverpassClient;
use App\Services\ProviderPause;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\HttpClient;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$port = filter_var($argv[1] ?? '', FILTER_VALIDATE_INT);
if ($port === false || $port < 1 || $port > 65535) {
    throw new InvalidArgumentException('Expected a local test port.');
}

$clock = new MockClock('2026-01-01 00:00:00 UTC');
$client = new OverpassClient(['http://127.0.0.1:' . $port . '/api'], '', HttpClient::create([
    'no_proxy' => '127.0.0.1',
    'max_duration' => 5,
]), $clock, new ProviderPause(new ArrayAdapter(), new NullLogger()), new NullLogger());

foreach (['first', 'second'] as $query) {
    if ($client->query($query) !== $query) {
        throw new RuntimeException('Unexpected response after redirect.');
    }
}

if ($clock->now()->format('H:i:s') !== '00:00:05') {
    throw new RuntimeException('Expected exactly one provider retry.');
}
