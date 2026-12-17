<?php

/**
 * This file contains class::SectionSwimLane
 * @package Runalyze\DataObjects\Training\View\Section
 */
/**
 * Section: Swim Lane
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Model\Swimdata;

class SectionSwimLane extends TrainingViewSectionTabbedPlot
{
    protected function setHeaderAndRows(): void
    {
        $this->appendRowTabbedPlot(new SectionSwimLaneRow($this->Context, $this->translator));
        $this->Header = $this->translator->trans('Lanes');
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return $this->Context->swimdata()
            ->has(Swimdata\Entity::STROKE);
    }

    /**
     * CSS-ID
     */
    protected function cssId(): string
    {
        return 'swim-laps';
    }
}
