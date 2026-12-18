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

// PHPStan needs a placeholder for the legacy database prefix without running the test bootstrap.
if (! defined('PREFIX')) {
    define('PREFIX', 'runalyze_');
}
