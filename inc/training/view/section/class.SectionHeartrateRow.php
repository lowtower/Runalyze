<?php

/**
 * This file contains class::SectionHeartrateRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\HeartRateChartFactory;
use Runalyze\Configuration;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\Box;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Heartrate
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionHeartrateRow extends TrainingViewSectionRowTabbedPlot
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?ActivityPresentationContext $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context, $translator);
    }

    /**
     * Set plot
     */
    protected function setRightContent()
    {
        $this->addRightContent('plot', $this->translator->trans('Heartrate plot'), new HeartRateChartFactory($this->translator)->create(
            $this->Context,
            $this->Context->configuration()?->getGeneral()->getHeartRateUnit() ?? Configuration::General($this->translator)->heartRateUnit(),
            $this->Context->configuration()?->getMaximalHeartRate() ?? Configuration::Data($this->translator)->HRmax(),
            $this->Context->configuration()?->getRestingHeartRate() ?? Configuration::Data($this->translator)->HRrest(),
            $this->Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem(),
            $this->Context->configuration()?->getActivityView()->shouldSmoothCurves() ?? Configuration::ActivityView($this->translator)->smoothCurves()
        ));

        if (
            $this->Context->trackdata()
                ->has(\Runalyze\Model\Trackdata\Entity::HEARTRATE)
            && $this->Context->trackdata()
                ->has(\Runalyze\Model\Trackdata\Entity::TIME)
        ) {
            $Table = new TableZonesHeartrate($this->Context, $this->translator);

            $this->addRightContent('zones', $this->translator->trans('Heartrate zones'), $Table->templateData() ?? '');
        }
    }

    protected function setContent()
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
    protected function addAverageHeartrate()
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
     * #TSC Add: average heartrate of active rounds
     */
    protected function addAverageHeartrateActive()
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
    protected function addCaloriesAndTrimp()
    {
        if ($this->Context->activity()->energy() > 0 || $this->Context->activity()->trimp() > 0) {
            $this->BoxedValues[] = new Box\Energy($this->Context);
            $this->BoxedValues[] = new Box\Trimp($this->Context, $this->translator);
        }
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
