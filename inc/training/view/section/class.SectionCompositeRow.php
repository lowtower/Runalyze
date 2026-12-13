<?php

/**
 * This file contains class::SectionCompositeRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\CompositeChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute;
use Runalyze\Bundle\CoreBundle\Component\Map\Map;
use Runalyze\Configuration;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInDecimalFormatUnit;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Runalyze\View\Activity\Box;
use Runalyze\View\Activity\Context;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Heartrate
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionCompositeRow extends TrainingViewSectionRowTabbedPlot
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?Context $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context, $translator);
    }

    protected function addMap(): void
    {
        if ($this->Context->hasRoute() && $this->Context->route()->hasPositionData() && ! $this->Context->hideMap()) {
            $configuration = $this->Context->configuration()?->getActivityView();
            $map = new Map(
                'map-' . $this->Context->activity()->id(),
                $configuration?->getMapLayer() ?? Configuration::ActivityView($this->translator)->mapLayer(),
                $configuration?->isMapZoomOnScrollEnabled() ?? Configuration::ActivityView($this->translator)->mapZoomOnScroll(),
                $this->translator->trans('There was a problem trying to show the map.')
            );
            $map->addRoute(
                new ActivityRoute(
                    'route-' . $this->Context->activity()->id(),
                    $this->Context->route(),
                    $this->Context->trackdata(),
                    translator: $this->translator,
                    configuration: $this->Context->configuration()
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
        if (($this->Context->configuration()?->getActivityView()->getPlotMode() ?? Configuration::ActivityView($this->translator)->plotMode())->showCollection() && ($this->Context->configuration()?->getActivityView()->showMapFirst() ?? Configuration::ActivityView($this->translator)->mapFirst())) {
            $this->addMap();
        }

        $this->addRightContent('plot', $this->translator->trans('Composite plot'), $this->getPlot());

        if ($this->Context->trackdata()->has(\Runalyze\Model\Trackdata\Entity::PACE)) {
            $Table = new TableZonesPace($this->Context, $this->translator);

            $this->addRightContent('zones-pace', $this->translator->trans('Pace zones'), $Table->templateData() ?? '');
        }

        if ($this->Context->trackdata()->has(\Runalyze\Model\Trackdata\Entity::HEARTRATE)) {
            $Table = new TableZonesHeartrate($this->Context, $this->translator);

            $this->addRightContent('zones-hr', $this->translator->trans('Heart rate zones'), $Table->templateData() ?? '');
        }
    }

    protected function getPlot(): ActivityChart
    {
        $configuration = $this->Context->configuration()?->getActivityView();
        $minimum = $configuration?->getPaceAxisMinimum() ?? Configuration::ActivityView($this->translator)->paceYaxisMinimum();
        $maximum = $configuration?->getPaceAxisMaximum() ?? Configuration::ActivityView($this->translator)->paceYaxisMaximum();

        return new CompositeChartFactory($this->translator)->create(
            $this->Context,
            $this->Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem(),
            $this->Context->configuration()?->getGeneral()->getHeartRateUnit() ?? Configuration::General($this->translator)->heartRateUnit(),
            $this->Context->configuration()?->getMaximalHeartRate() ?? Configuration::Data($this->translator)->HRmax(),
            $this->Context->configuration()?->getRestingHeartRate() ?? Configuration::Data($this->translator)->HRrest(),
            $configuration?->shouldSmoothCurves() ?? Configuration::ActivityView($this->translator)->smoothCurves(),
            ($configuration?->getPaceAxisType() ?? Configuration::ActivityView($this->translator)->paceAxisType())->valueAsString(),
            $configuration?->ignorePaceOutliers() ?? Configuration::ActivityView($this->translator)->ignorePaceOutliers(),
            ($configuration?->getPlotMode() ?? Configuration::ActivityView($this->translator)->plotMode())->showCollection(),
            $minimum->automatic() ? null : (int) $minimum->value(),
            $maximum->automatic() ? null : (int) $maximum->value()
        );
    }

    protected function setContent()
    {
        $showElevation = ($this->Context->configuration()?->getActivityView()->getPlotMode() ?? Configuration::ActivityView($this->translator)->plotMode())->showCollection();

        if (($this->Context->configuration()?->getActivityView()->getPlotMode() ?? Configuration::ActivityView($this->translator)->plotMode())->showCollection() && ($this->Context->configuration()?->getActivityView()->showMapFirst() ?? Configuration::ActivityView($this->translator)->mapFirst())) {
            $this->BoxedValues[] = new Box\Distance($this->Context, $this->translator);
            $this->BoxedValues[] = new BoxedValue($this->Context->dataview()->duration()->string(), '', $this->translator->trans('Time'));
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

        if (($this->Context->configuration()?->getActivityView()->getPlotMode() ?? Configuration::ActivityView($this->translator)->plotMode())->showCollection() && ($this->Context->configuration()?->getActivityView()->showMapFirst() ?? Configuration::ActivityView($this->translator)->mapFirst())) {
            $this->BoxedValues[] = new BoxedValue($this->Context->dataview()->elapsedTime(), '', $this->translator->trans('Elapsed time'));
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
            $this->BoxedValues[] = new Activity\Box\Pace($this->Context, $this->translator);

            if ($this->Context->sport()->getSpeedUnit() instanceof AbstractPaceInDecimalFormatUnit) {
                $this->BoxedValues[] = new Activity\Box\PaceAlternative($this->Context, $this->translator);
            } else {
                $this->BoxedValues[] = new Activity\Box\Speed($this->Context, $this->translator);
            }

            // #TSC show also GAP
            if (Activity\Box\GradeAdjustedPace::hasPace($this->Context)) {
                $this->BoxedValues[] = new Activity\Box\GradeAdjustedPace($this->Context, $this->translator);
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
            $Linker = new Activity\Linker($this->Context->activity(), $this->translator);
            $InfoLink = '<a data-size="small" class="window" href="' . $Linker->urlToVO2maxinfo() . '">' . $this->translator->trans('More about VO<sub>2</sub>max calculation') . '</a>';

            $this->Footer .= HTML::info($InfoLink);
        }
    }

    /**
     * Add: average heartrate
     */
    protected function addAverageHeartrate()
    {
        if ($this->Context->activity()->hrAvg() > 0) {
            $this->BoxedValues[] = new BoxedValue((string) $this->Context->dataview()->hrAvg()->inBPM(), 'bpm', $this->translator->trans('avg.') . ' ' . $this->translator->trans('Heart rate'));

            if ($this->Context->dataview()->hrMax()->canShowInHRmax()) {
                $this->BoxedValues[] = new BoxedValue((string) $this->Context->dataview()->hrAvg()->inPercent(), '&#37;', $this->translator->trans('avg.') . ' ' . $this->translator->trans('Heart rate'));
            }
        }

        // #TSC: also show active-HR (without rests) in the combined view
        $hr = $this->Context->activity()
            ->hrAvgActive();
        if ($hr > 0 && $hr != $this->Context->activity()->hrAvg()) {
            $this->BoxedValues[] = new BoxedValue((string) $this->Context->dataview()->hrAvgActive()->inBPM(), 'bpm', '&#216; ' . $this->translator->trans('Heart rate') . ' active');
        }
    }

    /**
     * Add: average heartrate
     */
    protected function addMaximalHeartrate()
    {
        if ($this->Context->activity()->hrMax() > 0) {
            $this->BoxedValues[] = new Box\MaximalHeartRateInBPM($this->Context->dataview()->hrMax(), $this->translator);

            if ($this->Context->dataview()->hrMax()->canShowInHRmax()) {
                $this->BoxedValues[] = new Box\MaximalHeartRateInPercent($this->Context->dataview()->hrMax(), ! $this->Context->isShared(), $this->translator);
            }
        }
    }

    /**
     * Add: calories/trimp
     */
    protected function addCaloriesAndTrimp()
    {
        if ($this->Context->activity()->energy() > 0 || $this->Context->activity()->trimp() > 0) {
            $this->BoxedValues[] = new Box\Energy($this->Context, $this->translator);
            $this->BoxedValues[] = new Box\Trimp($this->Context, $this->translator);
        }
    }

    /**
     * Add: elevation
     */
    protected function addElevation()
    {
        if ($this->Context->activity()->distance() > 0 || $this->Context->activity()->elevation() > 0) {
            if ($this->Context->activity()->distance() > 0 && (! ($this->Context->configuration()?->getActivityView()->getPlotMode() ?? Configuration::ActivityView($this->translator)->plotMode())->showCollection() || ! ($this->Context->configuration()?->getActivityView()->showMapFirst() ?? Configuration::ActivityView($this->translator)->mapFirst()))) {
                $this->BoxedValues[] = new Box\Distance($this->Context, $this->translator);
            }

            // TODO: Calculated elevation?

            if ($this->Context->activity()->elevation() > 0) {
                // #TSC: show elevation only if available
                $this->BoxedValues[] = new Box\Elevation($this->Context);

                if ($this->Context->activity()->distance() > 0) {
                    $this->BoxedValues[] = new Box\Gradient($this->Context, $this->translator);
                }

                $this->BoxedValues[] = new Box\ElevationUpDown($this->Context, $this->translator);
            }
        }
    }

    /**
     * Add: course
     */
    protected function addCourse()
    {
        if ($this->Context->hasRoute() && $this->Context->route()->name() !== '') {
            $PathBox = new BoxedValue($this->Context->route()->name(), '', $this->translator->trans('Course'));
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
            $Linker = new Activity\Linker($this->Context->activity(), $this->translator);
            $InfoLink = '<a class="window" href="' . $Linker->urlToElevationInfo() . '">' . $this->translator->trans('More about elevation') . '</a>';
            $this->Footer .= HTML::info($InfoLink);
        }

        if ($this->Context->route()->hasCorrectedElevations()) {
            $this->Footer .= HTML::info($this->translator->trans('Elevation data were corrected.'));
        } elseif ($this->Context->route()->hasOriginalElevations() && ($this->Context->configuration()?->getActivityForm()->isAutomaticElevationCorrectionActivated() ?? Configuration::ActivityForm($this->translator)->correctElevation())) {
            $this->Footer .= HTML::warning($this->translator->trans('Elevation data are not corrected.'));
        }

        // TODO: Add link to correct them now!
    }

    /**
     * Add: FitTrainingEffect
     */
    protected function addFitTrainingEffect()
    {
        if ($this->Context->activity()->fitTrainingEffect() > 0) {
            $this->BoxedValues[] = new Box\FitTrainingEffect($this->Context, $this->translator);
        }
    }

    /**
     * Add: FitAnaerobicTrainingEffect
     * #TSC: new Anaerobic
     */
    protected function addFitAnaerobicTrainingEffect()
    {
        if ($this->Context->activity()->fitAnaerobicTrainingEffect() > 0) {
            $this->BoxedValues[] = new Box\FitAnaerobicTrainingEffect($this->Context, $this->translator);
        }
    }
}
