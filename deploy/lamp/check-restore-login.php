<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

// Read only the password assignment. Never log the input or the parser's exception.
$assignment = fgets(STDIN);
if ($assignment === false || fgets(STDIN) !== false || str_contains($assignment, '$(')) {
    exit(1);
}

try {
    // The installer generates a literal password. Recovery must also work after a failed Composer install.
    if (preg_match('/^DATABASE_PASSWORD=([a-zA-Z0-9._-]+)$/', $assignment, $matches)) {
        $password = $matches[1];
    } else {
        require dirname(__DIR__, 2) . '/vendor/autoload.php';
        $password = (new Dotenv())->parse($assignment)['DATABASE_PASSWORD'] ?? '';
    }

    if ($password === '') {
        exit(1);
    }

    new PDO('mysql:host=127.0.0.1;port=3306;dbname=runalyze', 'runalyze', $password, [
        PDO::ATTR_TIMEOUT => 5,
    ]);
} catch (Throwable) {
    exit(1);
}
