<?php

/**
 * This file contains class::SectionCompositeRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\CompositeChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Map\Map;
use Runalyze\Configuration;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInDecimalFormatUnit;
use Runalyze\View\Activity;
use Runalyze\View\Activity\Box;
use Runalyze\View\Leaflet\Activity as LeafletActivity;

/**
 * Row: Heartrate
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionCompositeRow extends TrainingViewSectionRowTabbedPlot
{
    protected function addMap(): void
    {
        if ($this->Context->hasRoute() && $this->Context->route()->hasPositionData() && ! $this->Context->hideMap()) {
            $configuration = Configuration::ActivityView();
            $map = new Map(
                'map-' . $this->Context->activity()->id(),
                $configuration->mapLayer(),
                $configuration->mapZoomOnScroll(),
                __('There was a problem trying to show the map.')
            );
            $map->addRoute(
                new LeafletActivity(
                    'route-' . $this->Context->activity()->id(),
                    $this->Context->route(),
                    $this->Context->trackdata()
                )
            );

            $this->TopContent = '<div id="training-map">' . $map->code() . '</div>';
            $this->big = true;
        }
    }

    /**
     * Set plot
     */
    protected function setRightContent()
    {
        if (Configuration::ActivityView()->plotMode()->showCollection() && Configuration::ActivityView()->mapFirst()) {
            $this->addMap();
        }

        $this->addRightContent('plot', __('Composite plot'), $this->getPlot());

        if ($this->Context->trackdata()->has(\Runalyze\Model\Trackdata\Entity::PACE)) {
            $Table = new TableZonesPace($this->Context);

            $this->addRightContent('zones-pace', __('Pace zones'), $Table->templateData() ?? '');
        }

        if ($this->Context->trackdata()->has(\Runalyze\Model\Trackdata\Entity::HEARTRATE)) {
            $Table = new TableZonesHeartrate($this->Context);

            $this->addRightContent('zones-hr', __('Heart rate zones'), $Table->templateData() ?? '');
        }
    }

    protected function getPlot(): ActivityChart
    {
        $configuration = Configuration::ActivityView();
        $minimum = $configuration->paceYaxisMinimum();
        $maximum = $configuration->paceYaxisMaximum();

        return new CompositeChartFactory()->create(
            $this->Context,
            Configuration::General()->distanceUnitSystem(),
            Configuration::General()->heartRateUnit(),
            Configuration::Data()->HRmax(),
            Configuration::Data()->HRrest(),
            $configuration->smoothCurves(),
            $configuration->paceAxisType()->valueAsString(),
            $configuration->ignorePaceOutliers(),
            $configuration->plotMode()->showCollection(),
            $minimum->automatic() ? null : (int) $minimum->value(),
            $maximum->automatic() ? null : (int) $maximum->value()
        );
    }

    protected function setContent()
    {
        $showElevation = Configuration::ActivityView()->plotMode()->showCollection();

        if (Configuration::ActivityView()->plotMode()->showCollection() && Configuration::ActivityView()->mapFirst()) {
            $this->BoxedValues[] = new Box\Distance($this->Context);
            $this->BoxedValues[] = new BoxedValue($this->Context->dataview()->duration()->string(), '', __('Time'));
        }

        $this->addAveragePace();
        $this->addCalculations();

        $this->addAverageHeartrate();
        $this->addMaximalHeartrate();
        $this->addCaloriesAndTrimp();

        // #TSC: add effects
        $this->addFitTrainingEffect();
        $this->addFitAnaerobicTrainingEffect();

        if ($showElevation) {
            $this->addElevation();
        }

        if (Configuration::ActivityView()->plotMode()->showCollection() && Configuration::ActivityView()->mapFirst()) {
            $this->BoxedValues[] = new BoxedValue($this->Context->dataview()->elapsedTime(), '', __('Elapsed time'));
        }

        foreach ($this->BoxedValues as &$Value) {
            $Value->defineAsFloatingBlock('w50');
        }

        if ($showElevation) {
            $this->addCourse();
        }

        $this->addVO2maxInfoLink();

        if ($showElevation && $this->Context->hasRoute() && $this->Context->route()->hasElevations()) {
            $this->addElevationInfoLink();
        }
    }

    /**
     * Add: average pace
     */
    protected function addAveragePace()
    {
        if ($this->Context->activity()->distance() > 0 && $this->Context->activity()->duration() > 0) {
            $this->BoxedValues[] = new Activity\Box\Pace($this->Context);

            if ($this->Context->sport()->getSpeedUnit() instanceof AbstractPaceInDecimalFormatUnit) {
                $this->BoxedValues[] = new Activity\Box\PaceAlternative($this->Context);
            } else {
                $this->BoxedValues[] = new Activity\Box\Speed($this->Context);
            }

            // #TSC show also GAP
            if (Activity\Box\GradeAdjustedPace::hasPace($this->Context)) {
                $this->BoxedValues[] = new Activity\Box\GradeAdjustedPace($this->Context);
            }
        }
    }

    /**
     * Add: vo2max
     */
    protected function addCalculations()
    {
        if ($this->Context->dataview()->vo2max()->value() > 0) {
            $this->BoxedValues[] = new BoxedValue(Helper::Unknown($this->Context->dataview()->vo2max()->value(), '-'), '', 'VO<sub>2</sub>max', $this->Context->dataview()->effectiveVO2maxIcon());
        }
    }

    /**
     * Add info link
     */
    protected function addVO2maxInfoLink()
    {
        if (! $this->Context->isShared() && $this->Context->dataview()->vo2max()->value() > 0) {
            $Linker = new Activity\Linker($this->Context->activity());
            $InfoLink = '<a data-size="small" class="window" href="' . $Linker->urlToVO2maxinfo() . '">' . __('More about VO<sub>2</sub>max calculation') . '</a>';

            $this->Footer .= HTML::info($InfoLink);
        }
    }

    /**
     * Add: average heartrate
     */
    protected function addAverageHeartrate()
    {
        if ($this->Context->activity()->hrAvg() > 0) {
            $this->BoxedValues[] = new BoxedValue((string) $this->Context->dataview()->hrAvg()->inBPM(), 'bpm', __('avg.') . ' ' . __('Heart rate'));

            if ($this->Context->dataview()->hrMax()->canShowInHRmax()) {
                $this->BoxedValues[] = new BoxedValue((string) $this->Context->dataview()->hrAvg()->inPercent(), '&#37;', __('avg.') . ' ' . __('Heart rate'));
            }
        }

        // #TSC: also show active-HR (without rests) in the combined view
        $hr = $this->Context->activity()
            ->hrAvgActive();
        if ($hr > 0 && $hr != $this->Context->activity()->hrAvg()) {
            $this->BoxedValues[] = new BoxedValue((string) $this->Context->dataview()->hrAvgActive()->inBPM(), 'bpm', '&#216; ' . __('Heart rate') . ' active');
        }
    }

    /**
     * Add: average heartrate
     */
    protected function addMaximalHeartrate()
    {
        if ($this->Context->activity()->hrMax() > 0) {
            $this->BoxedValues[] = new Box\MaximalHeartRateInBPM($this->Context->dataview()->hrMax());

            if ($this->Context->dataview()->hrMax()->canShowInHRmax()) {
                $this->BoxedValues[] = new Box\MaximalHeartRateInPercent($this->Context->dataview()->hrMax(), ! $this->Context->isShared());
            }
        }
    }

    /**
     * Add: calories/trimp
     */
    protected function addCaloriesAndTrimp()
    {
        if ($this->Context->activity()->energy() > 0 || $this->Context->activity()->trimp() > 0) {
            $this->BoxedValues[] = new Box\Energy($this->Context);
            $this->BoxedValues[] = new Box\Trimp($this->Context);
        }
    }

    /**
     * Add: elevation
     */
    protected function addElevation()
    {
        if ($this->Context->activity()->distance() > 0 || $this->Context->activity()->elevation() > 0) {
            if ($this->Context->activity()->distance() > 0 && (! Configuration::ActivityView()->plotMode()->showCollection() || ! Configuration::ActivityView()->mapFirst())) {
                $this->BoxedValues[] = new Box\Distance($this->Context);
            }

            // TODO: Calculated elevation?

            if ($this->Context->activity()->elevation() > 0) {
                // #TSC: show elevation only if available
                $this->BoxedValues[] = new Box\Elevation($this->Context);

                if ($this->Context->activity()->distance() > 0) {
                    $this->BoxedValues[] = new Box\Gradient($this->Context);
                }

                $this->BoxedValues[] = new Box\ElevationUpDown($this->Context);
            }
        }
    }

    /**
     * Add: course
     */
    protected function addCourse()
    {
        if ($this->Context->hasRoute() && $this->Context->route()->name() !== '') {
            $PathBox = new BoxedValue($this->Context->route()->name(), '', __('Course'));
            $PathBox->defineAsFloatingBlock('w100 flexible-height');

            $this->BoxedValues[] = $PathBox;
        }
    }

    /**
     * Add info link
     */
    protected function addElevationInfoLink()
    {
        if (! $this->Context->isShared()) {
            $Linker = new Activity\Linker($this->Context->activity());
            $InfoLink = '<a class="window" href="' . $Linker->urlToElevationInfo() . '">' . __('More about elevation') . '</a>';
            $this->Footer .= HTML::info($InfoLink);
        }

        if ($this->Context->route()->hasCorrectedElevations()) {
            $this->Footer .= HTML::info(__('Elevation data were corrected.'));
        } elseif ($this->Context->route()->hasOriginalElevations() && Configuration::ActivityForm()->correctElevation()) {
            $this->Footer .= HTML::warning(__('Elevation data are not corrected.'));
        }

        // TODO: Add link to correct them now!
    }

    /**
     * Add: FitTrainingEffect
     */
    protected function addFitTrainingEffect()
    {
        if ($this->Context->activity()->fitTrainingEffect() > 0) {
            $this->BoxedValues[] = new Box\FitTrainingEffect($this->Context);
        }
    }

    /**
     * Add: FitAnaerobicTrainingEffect
     * #TSC: new Anaerobic
     */
    protected function addFitAnaerobicTrainingEffect()
    {
        if ($this->Context->activity()->fitAnaerobicTrainingEffect() > 0) {
            $this->BoxedValues[] = new Box\FitAnaerobicTrainingEffect($this->Context);
        }
    }
}
