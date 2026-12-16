<?php

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * This file contains class::SectionRoute
 * @package Runalyze\DataObjects\Training\View\Section
 */
/**
 * Section: Route
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionRoute extends TrainingViewSection
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?ActivityPresentationContext $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context);
    }

    protected function setHeaderAndRows()
    {
        $this->Header = $this->translator->trans('Course and elevation data');

        $this->appendRow(new SectionRouteRowElevation($this->Context, $this->translator));
        $this->appendRow(new SectionRouteRowMap($this->Context, $this->translator));
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return $this->Context->activity()
            ->elevation() > 0 || $this->Context->hasRoute();
    }
}
