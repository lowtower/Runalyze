<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Section;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Tool\AerobicDecoupling;
use App\Component\Sport\InternalSport;
use Symfony\Contracts\Translation\TranslatorInterface;

class SectionDecoupling extends TrainingViewSection
{
    private ?AerobicDecoupling $decoupling = null;

    private bool $isPower = false;

    public function __construct(
        ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    protected function setHeaderAndRows(): void
    {
        if ($this->decoupling instanceof AerobicDecoupling) {
            $this->Header = $this->translator->trans('Aerobic decoupling');
            $this->HelpUrl = 'glossary/aerobic-decoupling';

            $this->appendRow(new SectionDecouplingRow($this->Context, $this->decoupling, $this->isPower, $this->translator));
        }
    }

    protected function hasRequiredData(): bool
    {
        if (! $this->Context->hasTrackdata()) {
            return false;
        }

        // The speed of a ride depends too much on wind and gradient.
        if ($this->Context->sport()->internalSport === InternalSport::Running) {
            $this->decoupling = AerobicDecoupling::ofPace(
                $this->Context->trackdata(),
                $this->Context->hasRoute() && $this->Context->route()->hasElevations() ? $this->Context->route()->elevations() : []
            );
        } elseif ($this->Context->activity()->isPowerCalculated() !== true) {
            $this->isPower = true;
            $this->decoupling = AerobicDecoupling::ofPower($this->Context->trackdata());
        }

        return $this->decoupling instanceof AerobicDecoupling;
    }
}
