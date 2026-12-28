<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    // Keep the counters when the compiled container class changes.
    $services = $containerConfigurator->services();
    foreach (['registration', 'generation', 'password_recovery'] as $name) {
        $services->set('app.cache.' . $name)
            ->parent('cache.adapter.filesystem')
            ->tag('cache.pool', [
                'namespace' => 'runalyze.%kernel.environment%.limits.' . $name,
            ]);
    }

    $containerConfigurator->extension('cache', [
        'pools' => [
            'app.cache.activity_uploads' => [
                'adapter' => 'cache.app',
                'public' => true,
                'default_lifetime' => 86400,
            ],
            'app.cache.external_providers' => [
                'adapter' => $containerConfigurator->env() === 'test' ? 'cache.adapter.array' : 'cache.app',
            ],
            'doctrine.system_cache_pool' => [
                'adapter' => 'cache.system',
            ],
            'doctrine.result_cache_pool' => [
                'adapter' => 'cache.app',
            ],
        ],
    ]);

    if ($containerConfigurator->env() === 'test') {
        $containerConfigurator->extension('cache', [
            'directory' => '%kernel.cache_dir%/pools/app%env(default::TEST_TOKEN)%',
        ]);
    }
};
