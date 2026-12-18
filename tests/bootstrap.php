<?php

/**
 * Bootstrap for PHPUnit
 * @author Hannes Christiansen
 * @package Runalyze\PHPUnit
 */
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Filesystem\Filesystem;

error_reporting(E_ALL);

// The test timezone must be set before anything else is booted, so that the whole
// application (including the kernel and the compiled container) uses a well defined timezone.
$testTimezone = getenv('TEST_TIMEZONE') ?: 'Europe/Berlin';
ini_set('date.timezone', $testTimezone);
putenv('TZ=' . $testTimezone);
date_default_timezone_set($testTimezone);

require_once __DIR__ . '/../vendor/autoload.php';

new Dotenv()->bootEnv(__DIR__ . '/../.env');

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
$_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '1';

$_SERVER['REQUEST_URI'] = '/runalyze/index.php';
$_SERVER['SCRIPT_NAME'] = '/runalyze/index.php';

$cacheDirectory = sys_get_temp_dir() . '/runalyze-phpunit-' . bin2hex(random_bytes(16));
new Filesystem()->mkdir($cacheDirectory, 0700);
$_SERVER['RUNALYZE_TEST_LEGACY_CACHE_DIRECTORY'] = $_ENV['RUNALYZE_TEST_LEGACY_CACHE_DIRECTORY'] = $cacheDirectory;
putenv('RUNALYZE_TEST_LEGACY_CACHE_DIRECTORY=' . $cacheDirectory);

register_shutdown_function(static function () use ($cacheDirectory): void {
    new Filesystem()->remove($cacheDirectory);
});
