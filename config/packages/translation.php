<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $containerConfigurator->extension('translation', [
        'fallbacks' => ['en', '%app.locale%'],
        'paths' => [
            '%kernel.project_dir%/vendor/runalyze/translations/xlf',
        ],
        'providers' => null,
    ]);
};
