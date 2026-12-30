<?php

declare(strict_types=1);

use App\Services\WritableDirectories;

require __DIR__ . '/../src/Services/WritableDirectories.php';

try {
    (new WritableDirectories(dirname(__DIR__)))->createRuntimeDirectories();
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
