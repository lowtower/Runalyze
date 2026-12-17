<?php

declare(strict_types=1);

/**
 * This file contains class::SectionComposite
 * @package Runalyze\DataObjects\Training\View\Section
 */
/**
 * Section: Composite
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionComposite extends TrainingViewSectionTabbedPlot
{
    protected function setHeaderAndRows(): void
    {
        $this->Header = $this->translator->trans('Composite data');

        $this->appendRowTabbedPlot(new SectionCompositeRow($this->Context, $this->translator));
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return true;
    }

    /**
     * CSS-ID
     */
    protected function cssId(): string
    {
        return 'composite';
    }
}
