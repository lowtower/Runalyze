<?php

/**
 * This file contains class::ActivityView
 * @package Runalyze\Configuration\Category
 */

namespace Runalyze\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\ActivityPlotSettings;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldset;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration\Messages;
use Runalyze\Parameter\Application\ActivityPlotMode;
use Runalyze\Parameter\Application\ActivityPlotPrecision;
use Runalyze\Parameter\Application\ActivityRouteBreak;
use Runalyze\Parameter\Application\ActivityRoutePrecision;
use Runalyze\Parameter\Application\ElevationMethod;
use Runalyze\Parameter\Application\PaceAxisMaximum;
use Runalyze\Parameter\Application\PaceAxisMinimum;
use Runalyze\Parameter\Application\PaceAxisType;
use Runalyze\Parameter\Boolean;
use Runalyze\Parameter\Integer;
use Runalyze\Parameter\Select;
use Runalyze\Parameter\Textline;

/**
 * Configuration category: Activity view
 * @author Hannes Christiansen
 * @package Runalyze\Configuration\Category
 */
class ActivityView extends \Runalyze\Configuration\Category implements ActivityPlotSettings
{
    /**
     * Internal key
     */
    protected function key(): string
    {
        return 'activity-view';
    }

    protected function createHandles()
    {
        $this->createMapOptions();
        $this->createPlotOptions();
        $this->createPacePlotOptions();
        $this->createOtherOptions();
    }

    /**
     * Create: map options
     * - GMAP_PATH_PRECISION
     * - GMAP_PATH_BREAK
     * - TRAINING_LEAFLET_LAYER
     */
    protected function createMapOptions()
    {
        $this->createHandle('GMAP_PATH_PRECISION', new ActivityRoutePrecision($this->translator));
        $this->createHandle('GMAP_PATH_BREAK', new ActivityRouteBreak($this->translator));

        $this->createHandle('TRAINING_LEAFLET_LAYER', new Textline('OpenStreetMap'));
        $this->createHandle('TRAINING_MAP_SHOW_FIRST', new Boolean(false));
        $this->createHandle('TRAINING_MAP_ZOOM_ON_SCROLL', new Boolean(false));
    }

    public function routePrecision(): \Runalyze\Parameter&ActivityRoutePrecision
    {
        /** @var \Runalyze\Parameter\Application\ActivityRoutePrecision $parameter */
        $parameter = $this->object('GMAP_PATH_PRECISION');
        return $parameter;
    }

    public function routeBreak(): \Runalyze\Parameter&ActivityRouteBreak
    {
        /** @var \Runalyze\Parameter\Application\ActivityRouteBreak $parameter */
        $parameter = $this->object('GMAP_PATH_BREAK');
        return $parameter;
    }

    /**
     * Show map first
     */
    public function mapFirst(): bool
    {
        return $this->get('TRAINING_MAP_SHOW_FIRST');
    }

    public function mapLayer(): string
    {
        return $this->get('TRAINING_LEAFLET_LAYER');
    }

    public function updateLayer(string $layer): void
    {
        $this->object('TRAINING_LEAFLET_LAYER')
            ->set($layer);
        $this->updateValue($this->handle('TRAINING_LEAFLET_LAYER'));
    }

    /**
     * Map: zoom on scroll
     */
    public function mapZoomOnScroll(): bool
    {
        return $this->get('TRAINING_MAP_ZOOM_ON_SCROLL');
    }

    /**
     * Create: Plot options
     * - TRAINING_PLOT_SMOOTH
     * - TRAINING_PLOT_MODE
     * - TRAINING_PLOT_PRECISION
     */
    protected function createPlotOptions()
    {
        $this->createHandle('TRAINING_PLOT_SMOOTH', new Boolean(false));
        $this->createHandle('TRAINING_PLOT_XAXIS_TIME', new Boolean(false));

        $this->createHandle('TRAINING_PLOT_MODE', new ActivityPlotMode($this->translator));
        $this->createHandle('TRAINING_PLOT_PRECISION', new ActivityPlotPrecision($this->translator));

        $this->createHandle('TRAINING_PLOT_SPLITS_ZERO', new Boolean(true));
    }

    /**
     * Plot: smooth curves
     */
    public function smoothCurves(): bool
    {
        return $this->get('TRAINING_PLOT_SMOOTH');
    }

    /**
     * Plot: use time as x-axis
     */
    public function usesTimeAsXAxis(): bool
    {
        return $this->get('TRAINING_PLOT_XAXIS_TIME');
    }

    public function plotMode(): \Runalyze\Parameter&ActivityPlotMode
    {
        /** @var \Runalyze\Parameter\Application\ActivityPlotMode $parameter */
        $parameter = $this->object('TRAINING_PLOT_MODE');
        return $parameter;
    }

    public function showMapFirst(): bool
    {
        return $this->mapFirst();
    }

    public function getPlotMode(): ActivityPlotMode
    {
        return $this->plotMode();
    }

    public function shouldSmoothCurves(): bool
    {
        return $this->smoothCurves();
    }

    public function getPaceAxisMinimum(): PaceAxisMinimum
    {
        return $this->paceYaxisMinimum();
    }

    public function getPaceAxisMaximum(): PaceAxisMaximum
    {
        return $this->paceYaxisMaximum();
    }

    public function getPaceAxisType(): PaceAxisType
    {
        return $this->paceAxisType();
    }

    public function getPlotPrecision(): ActivityPlotPrecision
    {
        return $this->plotPrecision();
    }

    public function plotPrecision(): \Runalyze\Parameter&ActivityPlotPrecision
    {
        /** @var \Runalyze\Parameter\Application\ActivityPlotPrecision $parameter */
        $parameter = $this->object('TRAINING_PLOT_PRECISION');
        return $parameter;
    }

    public function startSplitsAtZero(): bool
    {
        return $this->get('TRAINING_PLOT_SPLITS_ZERO');
    }

    /**
     * Create: Plot options for pace
     * - PACE_Y_LIMIT_MAX
     * - PACE_Y_LIMIT_MIN
     * - PACE_Y_AXIS_TYPE
     * - PACE_HIDE_OUTLIERS
     */
    protected function createPacePlotOptions(): void
    {
        $this->createHandle('PACE_Y_LIMIT_MIN', new PaceAxisMinimum($this->translator));
        $this->createHandle('PACE_Y_LIMIT_MAX', new PaceAxisMaximum($this->translator));

        $this->createHandle('PACE_Y_AXIS_TYPE', new PaceAxisType($this->translator));

        $this->createHandle('PACE_HIDE_OUTLIERS', new Boolean(false));
    }

    /**
     * Pace: Y axis minimum
     */
    public function paceYaxisMinimum(): \Runalyze\Parameter&PaceAxisMinimum
    {
        /** @var \Runalyze\Parameter\Application\PaceAxisMinimum $parameter */
        $parameter = $this->object('PACE_Y_LIMIT_MIN');
        return $parameter;
    }

    /**
     * Pace: Y axis maximum
     */
    public function paceYaxisMaximum(): \Runalyze\Parameter&PaceAxisMaximum
    {
        /** @var \Runalyze\Parameter\Application\PaceAxisMaximum $parameter */
        $parameter = $this->object('PACE_Y_LIMIT_MAX');
        return $parameter;
    }

    /**
     * Pace axis
     */
    public function paceAxisType(): \Runalyze\Parameter&PaceAxisType
    {
        /** @var \Runalyze\Parameter\Application\PaceAxisType $parameter */
        $parameter = $this->object('PACE_Y_AXIS_TYPE');
        return $parameter;
    }

    public function ignorePaceOutliers(): bool
    {
        return $this->get('PACE_HIDE_OUTLIERS');
    }

    /**
     * Create: Plot options
     * - TRAINING_DECIMALS
     * - SHOW_SECTIONS_FULLHEIGHT
     * - ELEVATION_METHOD
     * - ELEVATION_TRESHOLD
     */
    protected function createOtherOptions(): void
    {
        $this->createHandle('TRAINING_DECIMALS', new Select('1', [
            'options' => ['0', '1', '2', '3'],
        ]));

        $this->createHandle('SHOW_SECTIONS_FULLHEIGHT', new Boolean(false));

        $this->createHandle('ELEVATION_METHOD', new ElevationMethod($this->translator));

        $this->createHandle('ELEVATION_TRESHOLD', new Integer(3));
    }

    /**
     * Decimals to display
     */
    public function decimals(): int
    {
        return (int) $this->get('TRAINING_DECIMALS');
    }

    /**
     * @return array<int, string>
     */
    public function decimalsOptions(): array
    {
        /** @var Select $parameter */
        $parameter = $this->object('TRAINING_DECIMALS');

        return $parameter->options();
    }

    /**
     * Show sections always in fullheight
     */
    public function showSectionsFullheight(): bool
    {
        return $this->get('SHOW_SECTIONS_FULLHEIGHT');
    }

    public function elevationMethod(): \Runalyze\Parameter&ElevationMethod
    {
        /** @var \Runalyze\Parameter\Application\ElevationMethod $parameter */
        $parameter = $this->object('ELEVATION_METHOD');
        return $parameter;
    }

    public function elevationMinDiff(): int
    {
        return $this->get('ELEVATION_TRESHOLD');
    }

    protected function registerOnchangeEvents(): void
    {
        $useCleanup = function (): void {
            Messages::useCleanup($this->translator);
        };

        $this->handle('TRAINING_PLOT_MODE')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING_AND_DATA_BROWSER);
        $this->handle('TRAINING_MAP_SHOW_FIRST')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $this->handle('TRAINING_MAP_ZOOM_ON_SCROLL')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);

        $this->handle('TRAINING_PLOT_XAXIS_TIME')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $this->handle('TRAINING_PLOT_MODE')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $this->handle('TRAINING_PLOT_SMOOTH')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $this->handle('PACE_Y_LIMIT_MIN')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $this->handle('PACE_Y_LIMIT_MAX')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $this->handle('PACE_Y_AXIS_TYPE')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $this->handle('PACE_HIDE_OUTLIERS')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $this->handle('TRAINING_PLOT_SPLITS_ZERO')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);

        $this->handle('TRAINING_PLOT_PRECISION')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);

        $this->handle('GMAP_PATH_BREAK')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $this->handle('GMAP_PATH_PRECISION')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);

        $this->handle('SHOW_SECTIONS_FULLHEIGHT')
            ->registerOnchangeFlag((string) ReloadFlag::TRAINING);

        $this->handle('ELEVATION_METHOD')
            ->registerOnchangeEvent($useCleanup);
        $this->handle('ELEVATION_TRESHOLD')
            ->registerOnchangeEvent($useCleanup);
    }

    public function createSettingsFieldset(): SettingsFieldset
    {
        $fieldset = new SettingsFieldset($this->translator->trans('Activity view'));

        $fieldset->addHandle($this->handle('TRAINING_DECIMALS'), [
            'label' => $this->translator->trans('Number of decimals'),
        ]);

        $fieldset->addHandle($this->handle('SHOW_SECTIONS_FULLHEIGHT'), [
            'label' => $this->translator->trans('Activity view: show rows in full height'),
            'tooltip' => $this->translator->trans('By default e.g. lap data will be scrollable and not shown completely.'),
        ]);

        $this->addHandlesForMapsTo($fieldset);
        $this->addHandlesForPlotsTo($fieldset);
        $this->addHandlesForElevationTo($fieldset);

        return $fieldset;
    }

    /**
     * Add handles for plots to fieldset
     */
    private function addHandlesForPlotsTo(SettingsFieldset $fieldset): void
    {
        $fieldset->addHandle($this->handle('TRAINING_PLOT_MODE'), [
            'label' => $this->translator->trans('Plots: combination'),
        ]);

        $fieldset->addHandle($this->handle('TRAINING_PLOT_PRECISION'), [
            'label' => $this->translator->trans('Plots: precision'),
            'tooltip' => $this->translator->trans('How many data points should be plotted?'),
        ]);

        $fieldset->addHandle($this->handle('TRAINING_PLOT_SMOOTH'), [
            'label' => $this->translator->trans('Plots: smooth curves'),
        ]);

        $fieldset->addHandle($this->handle('TRAINING_PLOT_XAXIS_TIME'), [
            'label' => $this->translator->trans('Plots: use time as x-axis'),
        ]);

        $fieldset->addHandle($this->handle('PACE_Y_LIMIT_MIN'), [
            'label' => $this->translator->trans('Pace plot: y-axis minimum'),
            'tooltip' => $this->translator->trans('Data points below this limit will be ignored. (only for min/km)'),
        ]);

        $fieldset->addHandle($this->handle('PACE_Y_LIMIT_MAX'), [
            'label' => $this->translator->trans('Pace plot: y-axis maximum'),
            'tooltip' => $this->translator->trans('Data points above this limit will be ignored. (only for min/km)'),
        ]);

        $fieldset->addHandle($this->handle('PACE_Y_AXIS_TYPE'), [
            'label' => $this->translator->trans('Pace plot: y-axis scale type'),
            'tooltip' => $this->translator->trans('Scale type that will be used to show pace on y-axis.'),
        ]);

        $fieldset->addHandle($this->handle('PACE_HIDE_OUTLIERS'), [
            'label' => $this->translator->trans('Pace plot: Ignore outliers'),
            'tooltip' => $this->translator->trans('Try to ignore outliers in the pace plot.'),
        ]);

        $fieldset->addHandle($this->handle('TRAINING_PLOT_SPLITS_ZERO'), [
            'label' => $this->translator->trans('Splits plot: use zero as axis minimum'),
        ]);
    }

    /**
     * Add handles for maps to fieldset
     */
    private function addHandlesForMapsTo(SettingsFieldset $fieldset): void
    {
        $fieldset->addHandle($this->handle('GMAP_PATH_BREAK'), [
            'label' => $this->translator->trans('Map: interrupt route'),
            'tooltip' => $this->translator->trans('The gps path can be interrupted in case of <em>interruptions</em> (e.g. by car/train/...).'
                . 'Finding these interruptions is not easy. You can define up to which distance (in seconds by average pace)'
                . 'between two data points can be interpolated.'),
        ]);

        $fieldset->addHandle($this->handle('GMAP_PATH_PRECISION'), [
            'label' => $this->translator->trans('Map: precision'),
            'tooltip' => $this->translator->trans('How many data points shoud be displayed?'),
        ]);

        $fieldset->addHandle($this->handle('TRAINING_MAP_SHOW_FIRST'), [
            'label' => $this->translator->trans('Map: show map first'),
            'tooltip' => $this->translator->trans('show map before plots'),
        ]);

        $fieldset->addHandle($this->handle('TRAINING_MAP_ZOOM_ON_SCROLL'), [
            'label' => $this->translator->trans('Map: zoom on scroll'),
        ]);
    }

    /**
     * Add handles for elevation to fieldset
     */
    private function addHandlesForElevationTo(SettingsFieldset $fieldset): void
    {
        $fieldset->addHandle($this->handle('ELEVATION_METHOD'), [
            'label' => $this->translator->trans('Elevation: smoothing'),
            'tooltip' => $this->translator->trans('Choose the algorithm to smooth the elevation data'),
        ]);

        $fieldset->addHandle($this->handle('ELEVATION_TRESHOLD'), [
            'label' => $this->translator->trans('Elevation: threshold'),
            'tooltip' => $this->translator->trans('Threshold for the smoothing algorithm'),
        ]);
    }
}
