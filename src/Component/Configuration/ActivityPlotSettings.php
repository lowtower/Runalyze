<?php

declare(strict_types=1);

namespace App\Component\Configuration;

use App\Component\Configuration\Parameter\ActivityPlotMode;
use App\Component\Configuration\Parameter\ActivityPlotPrecision;
use App\Component\Configuration\Parameter\PaceAxisMaximum;
use App\Component\Configuration\Parameter\PaceAxisMinimum;
use App\Component\Configuration\Parameter\PaceAxisType;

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
