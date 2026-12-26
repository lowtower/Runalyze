<?php

declare(strict_types=1);

namespace App\Component\Map;

use App\Component\Configuration\Parameter\ActivityRouteBreak;
use App\Component\Configuration\Parameter\ActivityRoutePrecision;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Configuration\RunalyzeConfigurationList;

final readonly class ActivityMapSettings
{
    public function __construct(
        public string $layer,
        public bool $zoomOnScroll,
        public ActivityRoutePrecision $routePrecision,
        public ActivityRouteBreak $routeBreak,
        public DistanceUnitSystem $distanceUnit
    ) {}

    public static function fromConfiguration(RunalyzeConfigurationList $configuration): self
    {
        $view = $configuration->getActivityView();

        return new self(
            $view->getMapLayer(),
            $view->isMapZoomOnScrollEnabled(),
            $view->getRoutePrecision(),
            $view->getRouteBreak(),
            $configuration->getGeneral()->getDistanceUnitSystem()
        );
    }
}
