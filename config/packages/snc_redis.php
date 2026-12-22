<?php

declare(strict_types=1);

use Predis\ClientInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $alias = 'default';
    $containerConfigurator->services()->alias(ClientInterface::class, 'snc_redis.' . $alias);

    $containerConfigurator->extension('snc_redis', [
        'clients' => [
            $alias => [
                'type' => 'predis',
                'alias' => $alias,
                'dsn' => '%redis.default.dsn%',
            ],
        ],
    ]);
};
