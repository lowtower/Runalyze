<?php

/**
 * This file contains class::SectionRouteOnlyMap
 * @package Runalyze\DataObjects\Training\View\Section
 */
/**
 * Section: Route
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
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
