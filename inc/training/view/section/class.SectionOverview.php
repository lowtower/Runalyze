<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * This file contains class::SectionOverview
 * @package Runalyze\DataObjects\Training\View\Section
 */
/**
 * Section: Overview
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionOverview extends TrainingViewSection
{
    public function __construct(
        ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    protected function setHeaderAndRows(): void
    {
        $this->Header = $this->translator->trans('Overview');

        $this->appendRow(new SectionOverviewRow($this->Context, $this->translator));
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return true;
    }
}
