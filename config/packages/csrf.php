<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $containerConfigurator->extension('framework', [
        'csrf_protection' => [
            'enabled' => true,
            'stateless_token_ids' => [
                'authenticate',
                'logout',
                'switch_user',
            ],
        ],
    ]);
};
