<?php

declare(strict_types=1);

// PHPStan needs a placeholder for the legacy database prefix without running the test bootstrap.
if (! defined('PREFIX')) {
    define('PREFIX', 'runalyze_');
}
