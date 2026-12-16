<?php

/**
 * This file contains class::SectionLaps
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Model\Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Section: Laps
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionLaps extends TrainingViewSectionTabbed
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
        $this->Header = $this->translator->trans('Laps');

        if (! $this->Context->activity()->splits()->isEmpty()) {
            $this->appendRowTabbed(new SectionLapsRowManual($this->Context, $this->translator), $this->translator->trans('Manual Laps'));
        }

        if ($this->Context->trackdata()->has(Trackdata\Entity::DISTANCE) && $this->Context->trackdata()->has(Trackdata\Entity::TIME)) {
            $this->appendRowTabbed(new SectionLapsRowComputed($this->Context, $this->translator), $this->translator->trans('Computed Laps'));
        }

        if ($this->Context->activity()->paceGoal()) {
            $this->appendRowTabbed(new SectionLapsRowPaceGoal($this->Context, $this->translator), $this->translator->trans('Pace Goal'));
        }
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        // #TSC only splits are needed as required-data, if the splits()->totalDistance() is 0, anyway show laps
        return (! $this->Context->activity()->splits()->isEmpty())
            || ($this->Context->trackdata()->has(Trackdata\Entity::DISTANCE) && $this->Context->trackdata()->has(Trackdata\Entity::TIME));
    }

    /**
     * CSS-ID
     */
    protected function cssId(): string
    {
        return 'laps';
    }
}
