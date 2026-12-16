<?php

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * This file contains class::SectionHRV
 * @package Runalyze\DataObjects\Training\View\Section
 */

/**
 * Section: HRV
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionHRV extends TrainingViewSectionTabbedPlot
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?ActivityPresentationContext $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context, $this->translator);
    }

    protected function setHeaderAndRows()
    {
        $this->Header = $this->translator->trans('Heart rate variability') . ' <a class="window" href="glossary/hrv"><i class="fa far fa-question-circle"></i></a>';

        $this->appendRowTabbedPlot(new SectionHRVRow($this->Context, $this->translator));
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return
            $this->Context->hasHRV()
        ;
    }

    /**
     * CSS-ID
     */
    protected function cssId(): string
    {
        return 'hrv';
    }
}
