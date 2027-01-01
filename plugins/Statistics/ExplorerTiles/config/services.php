<?php

declare(strict_types=1);

use Runalyze\Plugins\Statistics\ExplorerTiles\ExplorerTilesPresenter;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $containerConfigurator->services()
        ->set(ExplorerTilesPresenter::class)
        ->autowire()
        ->tag('runalyze.stat');
};
