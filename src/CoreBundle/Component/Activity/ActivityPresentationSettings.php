<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Configuration\ActivityPlotSettings;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityRoutePrivacy;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityMapSettings;

interface ActivityPresentationSettings extends ActivityViewSettings
{
    public function configuration(): ?RunalyzeConfigurationList;

    public function plotSettings(): ActivityPlotSettings;

    public function mapSettings(): ActivityMapSettings;

    public function routePrivacy(): ActivityRoutePrivacy;

    public function isAutomaticElevationCorrectionActivated(): bool;
}
