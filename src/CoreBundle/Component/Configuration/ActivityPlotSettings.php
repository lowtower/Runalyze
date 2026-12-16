<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use Runalyze\Parameter\Application\ActivityPlotMode;
use Runalyze\Parameter\Application\ActivityPlotPrecision;
use Runalyze\Parameter\Application\PaceAxisMaximum;
use Runalyze\Parameter\Application\PaceAxisMinimum;
use Runalyze\Parameter\Application\PaceAxisType;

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
