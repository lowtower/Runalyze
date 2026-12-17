<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

/**
 * Section: Route
 *
 * @author Hannes Christiansen
 */
class SectionRouteOnlyElevation extends SectionRoute
{
    protected function setHeaderAndRows(): void
    {
        $this->Header = $this->translator->trans('Elevation data');

        $this->appendRow(new SectionRouteRowElevation($this->Context, $this->translator));
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return $this->Context->activity()
            ->elevation() > 0;
    }
}
