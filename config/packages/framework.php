<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $slidingWindow = static function (string $variable, int $default, string $interval, string $pool) use ($containerConfigurator): array {
        $containerConfigurator->parameters()->set('env(' . $variable . ')', (string) $default);

        return [
            'policy' => 'sliding_window',
            'limit' => '%env(int:' . $variable . ')%',
            'interval' => $interval,
            'cache_pool' => $pool,
            'lock_factory' => 'lock.rate_limiter.factory',
        ];
    };

    $containerConfigurator->extension('framework', [
        'secret' => '%env(APP_SECRET)%',
        'http_method_override' => false,
        'http_client' => [
            'scoped_clients' => [
                // Used while a user waits for the response, so an unavailable provider must fail fast.
                // Status codes that usually carry a Retry-After header (429, 503) are not retried,
                // because the client would wait as long as the provider demands.
                'external_provider.client' => [
                    'scope' => 'https://.+',
                    'max_connect_duration' => 5,
                    'timeout' => 8,
                    'max_duration' => 10,
                    'retry_failed' => [
                        'max_retries' => 1,
                        'delay' => 500,
                        'http_codes' => [
                            0 => ['GET'],
                            502 => ['GET'],
                            504 => ['GET'],
                        ],
                    ],
                ],
            ],
        ],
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
                'registration_ip' => $slidingWindow('REGISTRATION_IP_LIMIT', 10, '15 minutes', 'app.cache.registration'),
                'backup_generation_account' => $slidingWindow('BACKUP_GENERATION_ACCOUNT_LIMIT', 3, '1 hour', 'app.cache.generation'),
                'poster_generation_account' => $slidingWindow('POSTER_GENERATION_ACCOUNT_LIMIT', 10, '15 minutes', 'app.cache.generation'),
                'password_recovery_ip' => $slidingWindow('PASSWORD_RECOVERY_IP_LIMIT', 10, '15 minutes', 'app.cache.password_recovery'),
                'password_recovery_account' => $slidingWindow('PASSWORD_RECOVERY_ACCOUNT_LIMIT', 3, '1 hour', 'app.cache.password_recovery'),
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
