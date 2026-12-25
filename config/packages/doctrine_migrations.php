<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $containerConfigurator->extension('doctrine_migrations', [
        'enable_service_migrations' => true,
        'migrations_paths' => [
            # namespace is arbitrary but should be different from App\Migrations
            # as migrations classes should NOT be autoloaded
            # 'DoctrineMigrations' => '%kernel.project_dir%/migrations'
            'Runalyze\Migrations' => '%kernel.project_dir%/migrations',
        ],
        'storage' => [
            'table_storage' => [
                'table_name' => '%app.database_prefix%migration_versions',
                'version_column_name' => 'version',
            ],
        ],
        'enable_profiler' => false,
        // MariaDB commits implicitly on schema changes, so new migrations are generated as non-transactional.
        'transactional' => false,
    ]);
};
