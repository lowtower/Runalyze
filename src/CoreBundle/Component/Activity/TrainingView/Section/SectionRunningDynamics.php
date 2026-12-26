<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;

/**
 * Section: Running dynamics
 *
 * @author Hannes Christiansen
 */
class SectionRunningDynamics extends TrainingViewSectionTabbedPlot
{
    protected function setHeaderAndRows(): void
    {
        $this->Header = $this->translator->trans('Running Dynamics');
        $this->HelpUrl = 'glossary/run-dynamics';

        $this->appendRowTabbedPlot(new SectionRunningDynamicsRow($this->Context, $this->translator));
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return
            $this->Context->trackdata()
                ->has(TrackSeries::CADENCE)
            || $this->Context->trackdata()
                ->has(TrackSeries::VERTICAL_OSCILLATION)
            || $this->Context->trackdata()
                ->has(TrackSeries::GROUNDCONTACT)
        ;
    }

    /**
     * CSS-ID
     */
    protected function cssId(): string
    {
        return 'runningdynamics';
    }
}
