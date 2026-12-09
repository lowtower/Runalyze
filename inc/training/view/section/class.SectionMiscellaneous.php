<?php

/**
 * This file contains class::SectionMiscellaneous
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\Context;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Section: Miscellaneous
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionMiscellaneous extends TrainingViewSectionTabbedPlot
{
    private readonly TranslatorInterface $translator;

    /**
     * @param bool $showCadence
     */
    public function __construct(
        ?Context $Context = null,
        protected $showCadence = true,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context, $this->translator);
    }

    protected function setHeaderAndRows()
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
