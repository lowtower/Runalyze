<?php

declare(strict_types=1);

use App\Component\Installation\LampConfiguration;

require __DIR__ . '/../src/Component/Installation/LampConfiguration.php';

$arguments = $_SERVER['argv'] ?? [];
$template = @file_get_contents(__DIR__ . '/../.env.dist');
$password = stream_get_contents(STDIN, 65);
if (! is_array($arguments) || count($arguments) !== 3 || ! is_string($arguments[1] ?? null) || ! is_string($arguments[2] ?? null) || $template === false || $password === false) {
    fwrite(STDERR, 'Provide a host name, database version, readable .env.dist and generated password on standard input.' . PHP_EOL);
    exit(1);
}

try {
    echo (new LampConfiguration())->render($template, $arguments[1], $arguments[2], $password);
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
