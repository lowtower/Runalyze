<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $parameters = $containerConfigurator->parameters();

    $parameters->set('db_test_empty_name', 'runalyze_test_empty');

    $parameters->set('database_prefix', 'runalyze_');

    $parameters->set('app.test_legacy_cache_directory', '%kernel.cache_dir%/legacy');
    $parameters->set('app.legacy_cache_directory', '%env(default:app.test_legacy_cache_directory:RUNALYZE_TEST_LEGACY_CACHE_DIRECTORY)%');
};
