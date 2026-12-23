<?php

declare(strict_types=1);

use Doctrine\DBAL\Driver\AbstractSQLiteDriver\Middleware\EnableForeignKeys;
use Runalyze\Bundle\CoreBundle\Component\Account\Registration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfigurationLoader;
use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\EquipmentStatisticsUpdater;
use Runalyze\Bundle\CoreBundle\Controller\AccountController;
use Runalyze\Bundle\CoreBundle\Controller\My\BodyValuesController;
use Runalyze\Bundle\CoreBundle\Controller\My\EquipmentController;
use Runalyze\Bundle\CoreBundle\Controller\My\SearchController;
use Runalyze\Bundle\CoreBundle\Controller\My\Tools\JsonImportToolController;
use Runalyze\Bundle\CoreBundle\Controller\My\Tools\ToolsController;
use Runalyze\Bundle\CoreBundle\Controller\Settings\SettingsController;
use Runalyze\Bundle\CoreBundle\EntityListener\ActivityListener;
use Runalyze\Bundle\CoreBundle\Form\Settings\AccountType;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\TotpAuthenticator;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityPresentationContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DataBrowserFactory;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $containerConfigurator): void {
    $services = $containerConfigurator->services();
    $services->defaults()
        ->public();

    $services->alias('test.registration', Registration::class);
    $services->alias('test.messenger_backup_serializer', '.messenger.transport.backup.signing_serializer');

    $services->set(EnableForeignKeys::class)
        ->tag('doctrine.middleware', [
            'connection' => 'default',
        ]);

    $services->set(MockClock::class)
        ->arg('$now', '2026-06-15T12:00:00+00:00');
    $services->get(AccountController::class)
        ->arg('$clock', service(MockClock::class));
    $services->get(BodyValuesController::class)
        ->arg('$clock', service(MockClock::class));

    $services->get(TotpAuthenticator::class)
        ->arg('$clock', service(MockClock::class));

    $services->set('test.activity_timestamp_clock', NativeClock::class);
    $services->get(ActivityListener::class)
        ->arg('$clock', service('test.activity_timestamp_clock'));

    $services->set('test.ui_clock', MockClock::class)
        ->arg('$now', '2027-01-01T12:00:00+00:00');
    $services->get(EquipmentController::class)
        ->arg('$clock', service('test.ui_clock'));
    $services->get(SettingsController::class)
        ->arg('$clock', service('test.ui_clock'));
    $services->get(AccountType::class)
        ->arg('$clock', service('test.ui_clock'));
    $services->get(SearchController::class)
        ->arg('$clock', service('test.ui_clock'))
        ->arg('$searchConnection', service('doctrine.dbal.unittest_connection'));
    $services->get(JsonImportToolController::class)
        ->arg('$connection', service('doctrine.dbal.unittest_connection'));
    $services->get(ToolsController::class)
        ->arg('$cleanupConnection', service('doctrine.dbal.unittest_connection'))
        ->arg('$databasePrefix', '%database_prefix.unittest%');
    $services->get(EquipmentStatisticsUpdater::class)
        ->arg('$connection', service('doctrine.dbal.unittest_connection'))
        ->arg('$databasePrefix', '%database_prefix.unittest%');
    $services->get(DatasetConfigurationLoader::class)
        ->arg('$connection', service('doctrine.dbal.unittest_connection'))
        ->arg('$tablePrefix', '%database_prefix.unittest%');
    $services->get(ActivityPresentationContextFactory::class)
        ->arg('$connection', service('doctrine.dbal.unittest_connection'))
        ->arg('$databasePrefix', '%database_prefix.unittest%');
    $services->get(DataBrowserFactory::class)
        ->arg('$connection', service('doctrine.dbal.unittest_connection'))
        ->arg('$databasePrefix', '%database_prefix.unittest%');

    $parameters = $containerConfigurator->parameters();

    // PHPUnit and CLI subprocesses may load different PHP-Parser copies through Rector.
    $parameters->set('.container.dumper.inline_class_loader', false);

    $parameters->set('app.database_host', '%env(string:DB_TEST_HOST)%');

    $parameters->set('app.database_port', '%env(int:DB_TEST_PORT)%');

    $parameters->set('app.database_name', '%env(string:DB_UNITTEST_NAME)%');

    $parameters->set('app.database_user', '%env(string:DB_TEST_USER)%');

    $parameters->set('app.database_password', '%env(string:DB_TEST_PASSWORD)%');

    $parameters->set('app.openweathermap_api_key', '');

    $parameters->set('app.meteostatnet_api_key', '');

    $parameters->set('app.open_meteo_enabled', false);

    $parameters->set('app.darksky_api_key', '');

    $parameters->set('test_sqlite_path', '%kernel.cache_dir%/test.db');

    $parameters->set('app.test_legacy_cache_directory', '%kernel.cache_dir%/legacy');
    $parameters->set('app.legacy_cache_directory', '%env(default:app.test_legacy_cache_directory:RUNALYZE_TEST_LEGACY_CACHE_DIRECTORY)%');

    $parameters->set('database_prefix', 'runalyze_test_');

    $parameters->set('database_prefix.functional', 'runalyze_test_');

    $parameters->set('database_prefix.unittest', 'runalyze_');
};
