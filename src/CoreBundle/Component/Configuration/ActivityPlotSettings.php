<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityPlotMode;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityPlotPrecision;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisMaximum;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisMinimum;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisType;

interface ActivityPlotSettings
{
    public function getPlotPrecision(): ActivityPlotPrecision;

    public function usesTimeAsXAxis(): bool;

    public function showMapFirst(): bool;

    public function getPlotMode(): ActivityPlotMode;

    public function shouldSmoothCurves(): bool;

    public function getPaceAxisMinimum(): PaceAxisMinimum;

    public function getPaceAxisMaximum(): PaceAxisMaximum;

    public function getPaceAxisType(): PaceAxisType;

    public function ignorePaceOutliers(): bool;

    public function startSplitsAtZero(): bool;

    public function showSectionsFullheight(): bool;
}
