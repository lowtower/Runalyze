<?php

/**
 * This file contains class::SectionMiscellaneous
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Section: Miscellaneous
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionMiscellaneous extends TrainingViewSectionTabbedPlot
{
    public function __construct(
        ActivityPresentationContext $Context,
        protected bool $showCadence,
        TranslatorInterface $translator
    ) {
        parent::__construct($Context, $translator);
    }

    protected function setHeaderAndRows(): void
    {
        $this->Header = $this->translator->trans('Miscellaneous');

        $this->appendRowTabbedPlot(new SectionMiscellaneousRow($this->Context, $this->showCadence, $this->translator));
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
        return 'misc';
    }
}
