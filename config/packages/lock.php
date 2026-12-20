<?php

declare(strict_types=1);

use Predis\ClientInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $containerConfigurator->extension('framework', [
        'lock' => [
            'resources' => [
                'rate_limiter' => ClientInterface::class,
            ],
        ],
    ]);
};
