<?php

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\ActivityPlotSettings;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityPlotMode;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityPlotPrecision;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityRouteBreak;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityRoutePrecision;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ElevationMethod;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisMaximum;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisMinimum;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisType;
use Runalyze\Configuration\Category\ActivityView as LegacyActivityView;

/**
 * @extends AbstractFormCategory<LegacyActivityView>
 */
class ActivityView extends AbstractFormCategory implements ActivityPlotSettings
{
    /**
     * @return array<string, string>
     */
    public function getDefaultVariables(): array
    {
        return [
            'GMAP_PATH_PRECISION' => '5',
            'GMAP_PATH_BREAK' => '15',
            'TRAINING_LEAFLET_LAYER' => 'OpenStreetMap',
            'TRAINING_MAP_SHOW_FIRST' => 'false',
            'TRAINING_MAP_ZOOM_ON_SCROLL' => 'false',
            'TRAINING_PLOT_SMOOTH' => 'false',
            'TRAINING_PLOT_XAXIS_TIME' => 'false',
            'TRAINING_PLOT_MODE' => 'all',
            'TRAINING_PLOT_PRECISION' => '200points',
            'TRAINING_PLOT_SPLITS_ZERO' => 'true',
            'PACE_Y_LIMIT_MIN' => '0',
            'PACE_Y_LIMIT_MAX' => '0',
            'PACE_Y_AXIS_TYPE' => 'AS_SPEED',
            'PACE_HIDE_OUTLIERS' => 'false',
            'TRAINING_DECIMALS' => '1',
            'SHOW_SECTIONS_FULLHEIGHT' => 'false',
            'ELEVATION_METHOD' => 'treshold',
            'ELEVATION_TRESHOLD' => '3',
        ];
    }

    public function showMapFirst(): bool
    {
        return $this->Variables['TRAINING_MAP_SHOW_FIRST'] == 'true';
    }

    public function getPlotMode(): ActivityPlotMode
    {
        $mode = new ActivityPlotMode($this->translator);
        $mode->set($this->Variables['TRAINING_PLOT_MODE']);

        return $mode;
    }

    public function getPlotPrecision(): ActivityPlotPrecision
    {
        $precision = new ActivityPlotPrecision($this->translator);
        $precision->set($this->Variables['TRAINING_PLOT_PRECISION']);

        return $precision;
    }

    public function usesTimeAsXAxis(): bool
    {
        return $this->Variables['TRAINING_PLOT_XAXIS_TIME'] === 'true';
    }

    public function shouldSmoothCurves(): bool
    {
        return $this->Variables['TRAINING_PLOT_SMOOTH'] === 'true';
    }

    public function isMapZoomOnScrollEnabled(): bool
    {
        return $this->Variables['TRAINING_MAP_ZOOM_ON_SCROLL'] === 'true';
    }

    public function getPaceAxisMinimum(): PaceAxisMinimum
    {
        $minimum = new PaceAxisMinimum($this->translator);
        $minimum->set($this->Variables['PACE_Y_LIMIT_MIN']);

        return $minimum;
    }

    public function getPaceAxisMaximum(): PaceAxisMaximum
    {
        $maximum = new PaceAxisMaximum($this->translator);
        $maximum->set($this->Variables['PACE_Y_LIMIT_MAX']);

        return $maximum;
    }

    public function getPaceAxisType(): PaceAxisType
    {
        $type = new PaceAxisType($this->translator);
        $type->set($this->Variables['PACE_Y_AXIS_TYPE']);

        return $type;
    }

    public function ignorePaceOutliers(): bool
    {
        return $this->Variables['PACE_HIDE_OUTLIERS'] === 'true';
    }

    public function startSplitsAtZero(): bool
    {
        return $this->Variables['TRAINING_PLOT_SPLITS_ZERO'] === 'true';
    }

    public function showSectionsFullheight(): bool
    {
        return $this->Variables['SHOW_SECTIONS_FULLHEIGHT'] === 'true';
    }

    public function getDecimals(): int
    {
        return (int) $this->Variables['TRAINING_DECIMALS'];
    }

    public function getElevationCalculationMethod(): ElevationMethod
    {
        $method = new ElevationMethod($this->translator);
        $method->setFromString($this->Variables['ELEVATION_METHOD']);

        return $method;
    }

    public function getElevationCalculationThreshold(): int
    {
        return (int) $this->Variables['ELEVATION_TRESHOLD'];
    }

    public function getRoutePrecision(): ActivityRoutePrecision
    {
        $precision = new ActivityRoutePrecision($this->translator);
        $precision->set($this->Variables['GMAP_PATH_PRECISION']);

        return $precision;
    }

    public function getRouteBreak(): ActivityRouteBreak
    {
        $routeBreak = new ActivityRouteBreak($this->translator);
        $routeBreak->set($this->Variables['GMAP_PATH_BREAK']);

        return $routeBreak;
    }

    public function getMapLayer(): string
    {
        return $this->Variables['TRAINING_LEAFLET_LAYER'];
    }

    public function updateMapLayer(string $layer): void
    {
        $this->Variables['TRAINING_LEAFLET_LAYER'] = $layer;
    }

    protected function getLegacyCategoryName(): string
    {
        return LegacyActivityView::class;
    }
}
