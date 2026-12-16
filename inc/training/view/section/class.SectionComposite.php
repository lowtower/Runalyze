<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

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
