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
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsField;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldset;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Parameter\Select;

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

    public function createSettingsFieldset(): SettingsFieldset
    {
        $decimals = new Select($this->getDefaultVariables()['TRAINING_DECIMALS'], [
            'options' => ['0', '1', '2', '3'],
        ]);
        $decimals->set($this->Variables['TRAINING_DECIMALS']);

        return new SettingsFieldset(
            'activity-view',
            $this->translator->trans('Activity view'),
            [
                new SettingsField(
                    'TRAINING_DECIMALS',
                    $decimals,
                    $this->translator->trans('Number of decimals')
                ),
                $this->createCheckbox(
                    'SHOW_SECTIONS_FULLHEIGHT',
                    $this->translator->trans('Activity view: show rows in full height'),
                    $this->translator->trans('By default e.g. lap data will be scrollable and not shown completely.'),
                    ReloadFlag::TRAINING
                ),
                new SettingsField(
                    'GMAP_PATH_BREAK',
                    $this->getRouteBreak(),
                    $this->translator->trans('Map: interrupt route'),
                    $this->translator->trans('The gps path can be interrupted in case of <em>interruptions</em> (e.g. by car/train/...).'
                        . 'Finding these interruptions is not easy. You can define up to which distance (in seconds by average pace)'
                        . 'between two data points can be interpolated.'),
                    ReloadFlag::TRAINING
                ),
                new SettingsField(
                    'GMAP_PATH_PRECISION',
                    $this->getRoutePrecision(),
                    $this->translator->trans('Map: precision'),
                    $this->translator->trans('How many data points shoud be displayed?'),
                    ReloadFlag::TRAINING
                ),
                $this->createCheckbox(
                    'TRAINING_MAP_SHOW_FIRST',
                    $this->translator->trans('Map: show map first'),
                    $this->translator->trans('show map before plots'),
                    ReloadFlag::TRAINING
                ),
                $this->createCheckbox(
                    'TRAINING_MAP_ZOOM_ON_SCROLL',
                    $this->translator->trans('Map: zoom on scroll'),
                    reloadFlag: ReloadFlag::TRAINING
                ),
                new SettingsField(
                    'TRAINING_PLOT_MODE',
                    $this->getPlotMode(),
                    $this->translator->trans('Plots: combination'),
                    reloadFlag: ReloadFlag::TRAINING
                ),
                new SettingsField(
                    'TRAINING_PLOT_PRECISION',
                    $this->getPlotPrecision(),
                    $this->translator->trans('Plots: precision'),
                    $this->translator->trans('How many data points should be plotted?'),
                    ReloadFlag::TRAINING
                ),
                $this->createCheckbox(
                    'TRAINING_PLOT_SMOOTH',
                    $this->translator->trans('Plots: smooth curves'),
                    reloadFlag: ReloadFlag::TRAINING
                ),
                $this->createCheckbox(
                    'TRAINING_PLOT_XAXIS_TIME',
                    $this->translator->trans('Plots: use time as x-axis'),
                    reloadFlag: ReloadFlag::TRAINING
                ),
                new SettingsField(
                    'PACE_Y_LIMIT_MIN',
                    $this->getPaceAxisMinimum(),
                    $this->translator->trans('Pace plot: y-axis minimum'),
                    $this->translator->trans('Data points below this limit will be ignored. (only for min/km)'),
                    ReloadFlag::TRAINING
                ),
                new SettingsField(
                    'PACE_Y_LIMIT_MAX',
                    $this->getPaceAxisMaximum(),
                    $this->translator->trans('Pace plot: y-axis maximum'),
                    $this->translator->trans('Data points above this limit will be ignored. (only for min/km)'),
                    ReloadFlag::TRAINING
                ),
                new SettingsField(
                    'PACE_Y_AXIS_TYPE',
                    $this->getPaceAxisType(),
                    $this->translator->trans('Pace plot: y-axis scale type'),
                    $this->translator->trans('Scale type that will be used to show pace on y-axis.'),
                    ReloadFlag::TRAINING
                ),
                $this->createCheckbox(
                    'PACE_HIDE_OUTLIERS',
                    $this->translator->trans('Pace plot: Ignore outliers'),
                    $this->translator->trans('Try to ignore outliers in the pace plot.'),
                    ReloadFlag::TRAINING
                ),
                $this->createCheckbox(
                    'TRAINING_PLOT_SPLITS_ZERO',
                    $this->translator->trans('Splits plot: use zero as axis minimum'),
                    reloadFlag: ReloadFlag::TRAINING
                ),
                new SettingsField(
                    'ELEVATION_METHOD',
                    $this->getElevationCalculationMethod(),
                    $this->translator->trans('Elevation: smoothing'),
                    $this->translator->trans('Choose the algorithm to smooth the elevation data')
                ),
                $this->createIntegerField(
                    'ELEVATION_TRESHOLD',
                    $this->translator->trans('Elevation: threshold'),
                    $this->translator->trans('Threshold for the smoothing algorithm')
                ),
            ]
        );
    }
}
