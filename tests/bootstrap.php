<?php

/**
 * Bootstrap for PHPUnit
 * @author Hannes Christiansen
 * @package Runalyze\PHPUnit
 */
use App\Kernel;
use App\Tests\Fixture\MariaDbAccountFixture;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Symfony\Component\Dotenv\Dotenv;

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

if (getenv('RUNALYZE_TEST_SKIP_LEGACY_BOOTSTRAP') !== '1') {
    $kernel = new Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
    $kernel->boot();

    try {
        $unittestConnection = $kernel->getContainer()->get('doctrine')->getConnection('unittest');
        MariaDbAccountFixture::reset($unittestConnection);
    } finally {
        $kernel->shutdown();
    }

    LegacyCache::createPool(LegacyCache::PATH)->clear();
}
