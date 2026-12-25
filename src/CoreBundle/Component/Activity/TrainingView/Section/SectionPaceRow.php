<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\BoxedValue;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableZonesPace;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\PaceChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Html\MessageRenderer;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInDecimalFormatUnit;
use Runalyze\Model\Trackdata;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Heartrate
 *
 * @author Hannes Christiansen
 */
class SectionPaceRow extends TrainingViewSectionRowTabbedPlot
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
        if ($this->Context->trackdata()->has(Trackdata\Entity::PACE)) {
            $configuration = $this->Context->activityPlotSettings();
            $minimum = $configuration->getPaceAxisMinimum();
            $maximum = $configuration->getPaceAxisMaximum();
            $this->addRightContent('plot', $this->translator->trans('Pace plot'), new PaceChartFactory($this->translator)->create(
                $this->Context,
                $this->Context->viewSettings()->distanceUnitSystem(),
                $configuration->shouldSmoothCurves(),
                $configuration->getPaceAxisType()->valueAsString(),
                $configuration->ignorePaceOutliers(),
                $minimum->automatic() ? null : (int) $minimum->value(),
                $maximum->automatic() ? null : (int) $maximum->value()
            ));
        }

        if (
            $this->Context->trackdata()
                ->has(Trackdata\Entity::PACE)
            && $this->Context->trackdata()
                ->has(Trackdata\Entity::TIME)
        ) {
            $Table = new TableZonesPace($this->Context, $this->translator);
            $tableData = $Table->templateData();

            if ($tableData === null) {
                $tableData = MessageRenderer::info($this->translator->trans("You'll be soon able to configure your own zones."));
            } else {
                $tableData['footer_hint'] .= MessageRenderer::info($this->translator->trans("You'll be soon able to configure your own zones."));
            }

            $this->addRightContent('zones', $this->translator->trans('Pace zones'), $tableData);
        }
    }

    protected function setContent(): void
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
    protected function addAveragePace(): void
    {
        if ($this->Context->activity()->distance() > 0 && $this->Context->activity()->duration() > 0) {
            $this->BoxedValues[] = new Box\Pace($this->Context, $this->translator);

            if ($this->Context->sport()->getSpeedUnit() instanceof AbstractPaceInDecimalFormatUnit) {
                $this->BoxedValues[] = new Box\PaceAlternative($this->Context, $this->translator);
            } else {
                $this->BoxedValues[] = new Box\Speed($this->Context, $this->translator);
            }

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
            $this->BoxedValues[] = new BoxedValue(BoxedValue::valueOrDash($this->Context->dataview()->vo2max()->value()), '', $this->translator->trans('Effective VO<sub>2</sub>max'), $this->Context->dataview()->effectiveVO2maxIcon());
        }
    }

    protected function addInfoLink(): void
    {
        if ($this->Context->dataview()->vo2max()->value() > 0) {
            if (! $this->Context->isShared()) {
                $Linker = new ActivityLinker($this->Context->activity());
                $InfoLink = '<a data-size="small" class="window" href="' . $Linker->urlToVO2maxinfo() . '">' . $this->translator->trans('More about VO<sub>2</sub>max estimation') . '</a>';

                $this->Footer = MessageRenderer::info($InfoLink);
            }
        }
    }
}
