<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $containerConfigurator->extension('framework', [
        'secret' => '%env(APP_SECRET)%',
        'http_method_override' => false,
        'http_client' => true,
        'handle_all_throwables' => true,
        'serializer' => [
            'enable_attributes' => true,
        ],
        'session' => [
            'storage_factory_id' => 'session.storage.factory.native',
            'handler_id' => 'session.handler.native_file',
            'save_path' => '%app.data_directory%/sessions',
            'cookie_secure' => $containerConfigurator->env() === 'prod' ? true : 'auto',
            'cookie_httponly' => true,
            'cookie_samesite' => 'lax',
        ],
        'form' => null,
        'rate_limiter' => [
            'limiters' => [
                'registration_ip' => [
                    'policy' => 'sliding_window',
                    'limit' => 10,
                    'interval' => '15 minutes',
                    'cache_pool' => 'app.cache.registration',
                ],
                'backup_generation_account' => [
                    'policy' => 'sliding_window',
                    'limit' => 3,
                    'interval' => '1 hour',
                    'cache_pool' => 'app.cache.generation',
                ],
                'poster_generation_account' => [
                    'policy' => 'sliding_window',
                    'limit' => 10,
                    'interval' => '15 minutes',
                    'cache_pool' => 'app.cache.generation',
                ],
                'password_recovery_ip' => [
                    'policy' => 'sliding_window',
                    'limit' => 10,
                    'interval' => '15 minutes',
                    'cache_pool' => 'app.cache.password_recovery',
                ],
                'password_recovery_account' => [
                    'policy' => 'sliding_window',
                    'limit' => 3,
                    'interval' => '1 hour',
                    'cache_pool' => 'app.cache.password_recovery',
                ],
            ],
        ],
        'assets' => null,
        'php_errors' => [
            'log' => true,
        ],
    ]);
    if ($containerConfigurator->env() === 'test') {
        $containerConfigurator->extension('framework', [
            'test' => true,
            'session' => [
                'storage_factory_id' => 'session.storage.factory.mock_file',
                'name' => 'MOCKSESSID',
            ],
        ]);
    }

    if ($containerConfigurator->env() === 'test_empty') {
        $containerConfigurator->extension('framework', [
            'test' => true,
            'session' => [
                'storage_factory_id' => 'session.storage.factory.mock_file',
                'name' => 'MOCKSESSID',
            ],
        ]);
    }
};
