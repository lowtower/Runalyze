<?php

declare(strict_types=1);

use Runalyze\Plugins\Statistics\Eddington\EddingtonStatisticsPresenter;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $containerConfigurator->services()
        ->set(EddingtonStatisticsPresenter::class)
        ->autowire()
        ->tag('runalyze.stat');
};
