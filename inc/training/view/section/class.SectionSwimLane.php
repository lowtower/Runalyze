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
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class SectionSwimLane extends TrainingViewSectionTabbedPlot
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?\Runalyze\View\Activity\Context $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context, $this->translator);
    }

    protected function setHeaderAndRows()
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
