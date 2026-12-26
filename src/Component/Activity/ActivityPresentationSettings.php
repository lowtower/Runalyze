<?php

declare(strict_types=1);

namespace App\Component\Activity;

use App\Component\Configuration\ActivityPlotSettings;
use App\Component\Configuration\Parameter\ActivityRoutePrivacy;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Map\ActivityMapSettings;

interface ActivityPresentationSettings extends ActivityViewSettings
{
    public function configuration(): ?RunalyzeConfigurationList;

    public function plotSettings(): ActivityPlotSettings;

    public function mapSettings(): ActivityMapSettings;

    public function routePrivacy(): ActivityRoutePrivacy;

    public function isAutomaticElevationCorrectionActivated(): bool;
}
