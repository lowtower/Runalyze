<?php

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * This file contains class::SectionHeartrate
 * @package Runalyze\DataObjects\Training\View\Section
 */
/**
 * Section: Heartrate
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionHeartrate extends TrainingViewSectionTabbedPlot
{
    public function __construct(
        ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context, $this->translator);
    }

    protected function setHeaderAndRows(): void
    {
        $this->Header = $this->translator->trans('Heartrate data');

        $this->appendRowTabbedPlot(new SectionHeartrateRow($this->Context, $this->translator));
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return $this->Context->activity()
            ->hrAvg() > 0;
    }

    /**
     * CSS-ID
     */
    protected function cssId(): string
    {
        return 'heartrate';
    }
}
