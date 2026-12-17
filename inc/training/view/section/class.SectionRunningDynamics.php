<?php

/**
 * This file contains class::SectionRunningDynamics
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Model\Trackdata;

/**
 * Section: Running dynamics
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionRunningDynamics extends TrainingViewSectionTabbedPlot
{
    protected function setHeaderAndRows(): void
    {
        $this->Header = $this->translator->trans('Running Dynamics') . ' <a class="window" href="glossary/run-dynamics"><i class="fa far fa-question-circle"></i></a>';

        $this->appendRowTabbedPlot(new SectionRunningDynamicsRow($this->Context, $this->translator));
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return
            $this->Context->trackdata()
                ->has(Trackdata\Entity::CADENCE)
            || $this->Context->trackdata()
                ->has(Trackdata\Entity::VERTICAL_OSCILLATION)
            || $this->Context->trackdata()
                ->has(Trackdata\Entity::GROUNDCONTACT)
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
