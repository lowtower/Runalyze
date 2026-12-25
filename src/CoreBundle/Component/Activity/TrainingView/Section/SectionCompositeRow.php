<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\BoxedValue;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableZonesHeartrate;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableZonesPace;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\CompositeChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Html\MessageRenderer;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute;
use Runalyze\Bundle\CoreBundle\Component\Map\Map;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInDecimalFormatUnit;
use Runalyze\Model\Trackdata;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Heartrate
 *
 * @author Hannes Christiansen
 */
class SectionCompositeRow extends TrainingViewSectionRowTabbedPlot
{
    public function __construct(
        ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    protected function addMap(): void
    {
        if ($this->Context->hasRoute() && $this->Context->route()->hasPositionData() && ! $this->Context->hideMap()) {
            $settings = $this->Context->activityMapSettings();

            $map = new Map(
                'map-' . $this->Context->activity()->id(),
                $settings->layer,
                $settings->zoomOnScroll,
                $this->translator->trans('There was a problem trying to show the map.')
            );
            $map->addRoute(
                new ActivityRoute(
                    'route-' . $this->Context->activity()->id(),
                    $this->Context->route(),
                    $this->translator,
                    $settings,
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
    protected function setRightContent(): void
    {
        if ($this->Context->activityPlotSettings()->getPlotMode()->showCollection() && $this->Context->activityPlotSettings()->showMapFirst()) {
            $this->addMap();
        }

        $this->addRightContent('plot', $this->translator->trans('Composite plot'), $this->getPlot());

        if ($this->Context->trackdata()->has(Trackdata\Entity::PACE)) {
            $Table = new TableZonesPace($this->Context, $this->translator);

            $this->addRightContent('zones-pace', $this->translator->trans('Pace zones'), $Table->templateData() ?? '');
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::HEARTRATE)) {
            $Table = new TableZonesHeartrate($this->Context, $this->translator);

            $this->addRightContent('zones-hr', $this->translator->trans('Heart rate zones'), $Table->templateData() ?? '');
        }
    }

    protected function getPlot(): ActivityChart
    {
        $configuration = $this->Context->activityPlotSettings();
        $minimum = $configuration->getPaceAxisMinimum();
        $maximum = $configuration->getPaceAxisMaximum();
        $athlete = $this->Context->viewSettings()->athlete();

        return new CompositeChartFactory($this->translator)->create(
            $this->Context,
            $this->Context->viewSettings()->distanceUnitSystem(),
            $this->Context->viewSettings()->heartRateUnit(),
            $athlete->maximalHR(),
            $athlete->restingHR(),
            $configuration->shouldSmoothCurves(),
            $configuration->getPaceAxisType()->valueAsString(),
            $configuration->ignorePaceOutliers(),
            $configuration->getPlotMode()->showCollection(),
            $minimum->automatic() ? null : (int) $minimum->value(),
            $maximum->automatic() ? null : (int) $maximum->value()
        );
    }

    protected function setContent(): void
    {
        $showElevation = $this->Context->activityPlotSettings()->getPlotMode()->showCollection();

        if ($this->Context->activityPlotSettings()->getPlotMode()->showCollection() && $this->Context->activityPlotSettings()->showMapFirst()) {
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

        if ($this->Context->activityPlotSettings()->getPlotMode()->showCollection() && $this->Context->activityPlotSettings()->showMapFirst()) {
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
    protected function addAveragePace(): void
    {
        if ($this->Context->activity()->distance() > 0 && $this->Context->activity()->duration() > 0) {
            $this->BoxedValues[] = new Box\Pace($this->Context, $this->translator);

            if ($this->Context->sport()->getSpeedUnit() instanceof AbstractPaceInDecimalFormatUnit) {
                $this->BoxedValues[] = new Box\PaceAlternative($this->Context, $this->translator);
            } else {
                $this->BoxedValues[] = new Box\Speed($this->Context, $this->translator);
            }

            // #TSC show also GAP
            if (Box\GradeAdjustedPace::hasPace($this->Context)) {
                $this->BoxedValues[] = new Box\GradeAdjustedPace($this->Context, $this->translator);
            }
        }
    }

    /**
     * Add: vo2max
     */
    protected function addCalculations(): void
    {
        if ($this->Context->dataview()->vo2max()->value() > 0) {
            $this->BoxedValues[] = new BoxedValue(BoxedValue::valueOrDash($this->Context->dataview()->vo2max()->value()), '', 'VO<sub>2</sub>max', $this->Context->dataview()->effectiveVO2maxIcon());
        }
    }

    /**
     * Add info link
     */
    protected function addVO2maxInfoLink(): void
    {
        if (! $this->Context->isShared() && $this->Context->dataview()->vo2max()->value() > 0) {
            $Linker = new ActivityLinker($this->Context->activity());
            $InfoLink = '<a data-size="small" class="window" href="' . $Linker->urlToVO2maxinfo() . '">' . $this->translator->trans('More about VO<sub>2</sub>max calculation') . '</a>';

            $this->Footer .= MessageRenderer::info($InfoLink);
        }
    }

    /**
     * Add: average heartrate
     */
    protected function addAverageHeartrate(): void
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
    protected function addMaximalHeartrate(): void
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
    protected function addCaloriesAndTrimp(): void
    {
        if ($this->Context->activity()->energy() > 0 || $this->Context->activity()->trimp() > 0) {
            $this->BoxedValues[] = new Box\Energy($this->Context);
            $this->BoxedValues[] = new Box\Trimp($this->Context, $this->translator);
        }
    }

    /**
     * Add: elevation
     */
    protected function addElevation(): void
    {
        if ($this->Context->activity()->distance() > 0 || $this->Context->activity()->elevation() > 0) {
            if ($this->Context->activity()->distance() > 0 && (! $this->Context->activityPlotSettings()->getPlotMode()->showCollection() || ! $this->Context->activityPlotSettings()->showMapFirst())) {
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
    protected function addCourse(): void
    {
        $routeName = $this->Context->visibleRouteName();

        if ($routeName !== '') {
            $PathBox = new BoxedValue(htmlspecialchars($routeName), '', $this->translator->trans('Course'));
            $PathBox->defineAsFloatingBlock('w100 flexible-height');

            $this->BoxedValues[] = $PathBox;
        }
    }

    /**
     * Add info link
     */
    protected function addElevationInfoLink(): void
    {
        if (! $this->Context->isShared()) {
            $Linker = new ActivityLinker($this->Context->activity());
            $InfoLink = '<a class="window" href="' . $Linker->urlToElevationInfo() . '">' . $this->translator->trans('More about elevation') . '</a>';
            $this->Footer .= MessageRenderer::info($InfoLink);
        }

        if ($this->Context->route()->hasCorrectedElevations()) {
            $this->Footer .= MessageRenderer::info($this->translator->trans('Elevation data were corrected.'));
        } elseif ($this->Context->route()->hasOriginalElevations() && $this->Context->isAutomaticElevationCorrectionActivated()) {
            $this->Footer .= MessageRenderer::warning($this->translator->trans('Elevation data are not corrected.'));
        }

        // TODO: Add link to correct them now!
    }

    /**
     * Add: FitTrainingEffect
     */
    protected function addFitTrainingEffect(): void
    {
        if ($this->Context->activity()->fitTrainingEffect() > 0) {
            $this->BoxedValues[] = new Box\FitTrainingEffect($this->Context, $this->translator);
        }
    }

    /**
     * Add: FitAnaerobicTrainingEffect
     * #TSC: new Anaerobic
     */
    protected function addFitAnaerobicTrainingEffect(): void
    {
        if ($this->Context->activity()->fitAnaerobicTrainingEffect() > 0) {
            $this->BoxedValues[] = new Box\FitAnaerobicTrainingEffect($this->Context, $this->translator);
        }
    }
}
