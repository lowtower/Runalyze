<?php

declare(strict_types=1);

use Runalyze\Plugins\Statistics\BestEfforts\BestEffortStatisticsPresenter;
use Runalyze\Plugins\Statistics\BestEfforts\CriticalSpeedPresenter;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $services = $containerConfigurator->services();
    $services->set(CriticalSpeedPresenter::class)
        ->autowire();
    $services->set(BestEffortStatisticsPresenter::class)
        ->autowire()
        ->tag('runalyze.stat');
};
