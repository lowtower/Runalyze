<?php

declare(strict_types=1);

use Runalyze\Plugins\Statistics\BestEfforts\BestEffortStatisticsPresenter;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $containerConfigurator->services()
        ->set(BestEffortStatisticsPresenter::class)
        ->autowire()
        ->tag('runalyze.stat');
};
