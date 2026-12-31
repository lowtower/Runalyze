<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Section;

/**
 * Section: Route
 *
 * @author Hannes Christiansen
 */
class SectionRouteOnlyMap extends SectionRoute
{
    protected function setHeaderAndRows(): void
    {
        $this->Header = $this->translator->trans('Course');

        $this->appendRow(new SectionRouteRowMap($this->Context, $this->translator));
    }

    /**
     * Has the training all required data?
     */
    protected function hasRequiredData(): bool
    {
        return $this->Context->hasRoute()
            && $this->Context->route()->hasPositionData()
            && ! $this->Context->hideMap();
    }
}
