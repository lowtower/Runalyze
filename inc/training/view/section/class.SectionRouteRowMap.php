<?php

/**
 * This file contains class::SectionRouteRowMap
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Leaflet;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Map
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionRouteRowMap extends TrainingViewSectionRowFullwidth
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?\Runalyze\View\Activity\Context $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context);
    }

    protected function setContent()
    {
        $this->id = 'training-map';

        if ($this->Context->hasRoute() && $this->Context->route()->hasPositionData() && ! $this->Context->hideMap()) {
            $Map = new Leaflet\Map('map-' . $this->Context->activity()->id(), translator: $this->translator);
            $Map->addRoute(
                new Leaflet\Activity(
                    'route-' . $this->Context->activity()->id(),
                    $this->Context->route(),
                    $this->Context->trackdata()
                    ,
                    translator: $this->translator
                )
            );

            $this->Content = $Map->code();
        }
    }
}
