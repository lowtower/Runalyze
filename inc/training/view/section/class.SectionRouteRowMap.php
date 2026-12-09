<?php

/**
 * This file contains class::SectionRouteRowMap
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Map\Map;
use Runalyze\Configuration;
use Runalyze\View\Leaflet\Activity as LeafletActivity;

/**
 * Row: Map
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionRouteRowMap extends TrainingViewSectionRowFullwidth
{
    protected function setContent(): void
    {
        $this->id = 'training-map';

        if ($this->Context->hasRoute() && $this->Context->route()->hasPositionData() && ! $this->Context->hideMap()) {
            $configuration = Configuration::ActivityView();
            $map = new Map(
                'map-' . $this->Context->activity()->id(),
                $configuration->mapLayer(),
                $configuration->mapZoomOnScroll(),
                __('There was a problem trying to show the map.')
            );
            $map->addRoute(
                new LeafletActivity(
                    'route-' . $this->Context->activity()->id(),
                    $this->Context->route(),
                    $this->Context->trackdata()
                )
            );

            $this->Content = $map->code();
        }
    }
}
