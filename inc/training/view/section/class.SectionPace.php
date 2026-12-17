<?php

/**
 * This file contains class::SectionPace
 * @package Runalyze\DataObjects\Training\View\Section
 */
/**
 * Section: Pace
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionPace extends TrainingViewSectionTabbedPlot
{
    protected function setHeaderAndRows(): void
    {
        $this->Header = $this->translator->trans('Pace data');

        $this->appendRowTabbedPlot(new SectionPaceRow($this->Context, $this->translator));
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return ($this->Context->activity()->distance() > 0 && $this->Context->activity()->duration() > 0) || $this->Context->trackdata()
            ->has(\Runalyze\Model\Trackdata\Entity::PACE);
    }

    /**
     * CSS-ID
     */
    protected function cssId(): string
    {
        return 'pace';
    }
}
