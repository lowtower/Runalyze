<?php

/**
 * This file contains class::SectionPaceRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\PaceChartFactory;
use Runalyze\Configuration;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInDecimalFormatUnit;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Heartrate
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionPaceRow extends TrainingViewSectionRowTabbedPlot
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
        if ($this->Context->trackdata()->has(\Runalyze\Model\Trackdata\Entity::PACE)) {
            $configuration = $this->Context->configuration()?->getActivityView();
            $minimum = $configuration?->getPaceAxisMinimum() ?? Configuration::ActivityView($this->translator)->paceYaxisMinimum();
            $maximum = $configuration?->getPaceAxisMaximum() ?? Configuration::ActivityView($this->translator)->paceYaxisMaximum();
            $this->addRightContent('plot', $this->translator->trans('Pace plot'), new PaceChartFactory($this->translator)->create(
                $this->Context,
                $this->Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem(),
                $configuration?->shouldSmoothCurves() ?? Configuration::ActivityView($this->translator)->smoothCurves(),
                ($configuration?->getPaceAxisType() ?? Configuration::ActivityView($this->translator)->paceAxisType())->valueAsString(),
                $configuration?->ignorePaceOutliers() ?? Configuration::ActivityView($this->translator)->ignorePaceOutliers(),
                $minimum->automatic() ? null : (int) $minimum->value(),
                $maximum->automatic() ? null : (int) $maximum->value()
            ));
        }

        if (
            $this->Context->trackdata()
                ->has(\Runalyze\Model\Trackdata\Entity::PACE)
            && $this->Context->trackdata()
                ->has(\Runalyze\Model\Trackdata\Entity::TIME)
        ) {
            $Table = new TableZonesPace($this->Context, $this->translator);
            $tableData = $Table->templateData();

            if ($tableData === null) {
                $tableData = HTML::info($this->translator->trans("You'll be soon able to configure your own zones."));
            } else {
                $tableData['footer_hint'] .= HTML::info($this->translator->trans("You'll be soon able to configure your own zones."));
            }

            $this->addRightContent('zones', $this->translator->trans('Pace zones'), $tableData);
        }
    }

    protected function setContent()
    {
        $this->addAveragePace();
        $this->addCalculations();

        foreach ($this->BoxedValues as &$Value) {
            $Value->defineAsFloatingBlock('w50');
        }

        if ($this->Context->dataview()->vo2max()->value() > 0) {
            $this->addInfoLink();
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
            $this->BoxedValues[] = new BoxedValue(Helper::Unknown($this->Context->dataview()->vo2max()->value(), '-'), '', $this->translator->trans('Effective VO<sub>2</sub>max'), $this->Context->dataview()->effectiveVO2maxIcon());
        }
    }

    protected function addInfoLink()
    {
        if ($this->Context->dataview()->vo2max()->value() > 0) {
            if (! $this->Context->isShared()) {
                $Linker = new Activity\Linker($this->Context->activity(), $this->translator);
                $InfoLink = '<a data-size="small" class="window" href="' . $Linker->urlToVO2maxinfo() . '">' . $this->translator->trans('More about VO<sub>2</sub>max estimation') . '</a>';

                $this->Footer = HTML::info($InfoLink);
            }
        }
    }
}
