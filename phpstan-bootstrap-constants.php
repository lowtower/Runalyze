<?php

declare(strict_types=1);

// Placeholder values for PHPStan static analysis only.
// Retain placeholders for legacy constant consumers during static analysis.
// Modern application code receives version and date through Symfony configuration.
if (! defined('RUNALYZE_VERSION')) {
    define('RUNALYZE_VERSION', '0.0.0');
}

if (! defined('RUNALYZE_DATE')) {
    define('RUNALYZE_DATE', '1970-01-01');
}

// Legacy procedural code still uses FRONTEND_PATH and PREFIX.
// The full test bootstrap provides these constants independently;
// PHPStan needs its own placeholders without running that bootstrap.
if (! defined('FRONTEND_PATH')) {
    define('FRONTEND_PATH', __DIR__ . '/inc/');
}

if (! defined('PREFIX')) {
    define('PREFIX', 'runalyze_');
}
