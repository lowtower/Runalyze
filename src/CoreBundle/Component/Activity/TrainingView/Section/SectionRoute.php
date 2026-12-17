<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Section: Route
 *
 * @author Hannes Christiansen
 */
class SectionRoute extends TrainingViewSection
{
    public function __construct(
        ActivityPresentationContext $Context,
        protected readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    protected function setHeaderAndRows(): void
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
