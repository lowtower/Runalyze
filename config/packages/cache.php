<?php

declare(strict_types=1);

use Predis\ClientInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    // Keep counters shared when the release directory or compiled container class changes.
    $services = $containerConfigurator->services();
    foreach (['registration', 'generation', 'password_recovery'] as $name) {
        $services->set('app.cache.' . $name)
            ->parent('cache.adapter.redis')
            ->tag('cache.pool', [
                'provider' => ClientInterface::class,
                'namespace' => 'runalyze.%kernel.environment%.limits.' . $name,
            ]);
    }

    $containerConfigurator->extension('framework', [
        'cache' => [
            'pools' => [
                'app.cache.activity_uploads' => [
                    'adapter' => 'cache.app',
                    'public' => true,
                    'default_lifetime' => 86400,
                ],
                'doctrine.system_cache_pool' => [
                    'adapter' => 'cache.system',
                ],
                'doctrine.result_cache_pool' => [
                    'adapter' => 'cache.app',
                ],
            ],
        ],
    ]);
};
