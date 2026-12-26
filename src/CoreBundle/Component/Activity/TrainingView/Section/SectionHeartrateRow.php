<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\BoxedValue;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableZonesHeartrate;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\HeartRateChartFactory;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Heartrate
 *
 * @author Hannes Christiansen
 */
class SectionHeartrateRow extends TrainingViewSectionRowTabbedPlot
{
    public function __construct(
        ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    /**
     * Set plot
     */
    protected function setRightContent(): void
    {
        $athlete = $this->Context->viewSettings()->athlete();
        $this->addRightContent('plot', $this->translator->trans('Heartrate plot'), new HeartRateChartFactory($this->translator)->create(
            $this->Context,
            $this->Context->viewSettings()->heartRateUnit(),
            $athlete->maximalHR,
            $athlete->restingHR,
            $this->Context->viewSettings()->distanceUnitSystem(),
            $this->Context->activityPlotSettings()->shouldSmoothCurves()
        ));

        if (
            $this->Context->trackdata()
                ->has(TrackSeries::HEARTRATE)
            && $this->Context->trackdata()
                ->has(TrackSeries::TIME)
        ) {
            $Table = new TableZonesHeartrate($this->Context, $this->translator);

            $this->addRightContent('zones', $this->translator->trans('Heartrate zones'), $Table->templateData() ?? '');
        }
    }

    protected function setContent(): void
    {
        $this->addAverageHeartrate();
        $this->addMaximalHeartrate();
        $this->addAverageHeartrateActive();
        $this->addCaloriesAndTrimp();
        $this->addFitTrainingEffect();
        $this->addFitAnaerobicTrainingEffect(); // #TSC: add Anaerobic to statistic-page to the heart-rate table

        foreach ($this->BoxedValues as &$Value) {
            $Value->defineAsFloatingBlock('w50');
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
     * #TSC Add: average heartrate of active rounds
     */
    protected function addAverageHeartrateActive(): void
    {
        $hr = $this->Context->activity()
            ->hrAvgActive();
        if ($hr > 0 && $hr != $this->Context->activity()->hrAvg()) {
            $this->BoxedValues[] = new BoxedValue((string) $this->Context->dataview()->hrAvgActive()->inBPM(), 'bpm', '&#216; ' . $this->translator->trans('Heart rate') . ' active');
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
