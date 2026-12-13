<?php

/**
 * This file contains class::SectionRouteRowMap
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute;
use Runalyze\Bundle\CoreBundle\Component\Map\Map;
use Runalyze\Configuration;
use Runalyze\Translation\TranslatorRegistry;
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

    protected function setContent(): void
    {
        $this->id = 'training-map';

        if ($this->Context->hasRoute() && $this->Context->route()->hasPositionData() && ! $this->Context->hideMap()) {
            $configuration = $this->Context->configuration()?->getActivityView();
            $map = new Map(
                'map-' . $this->Context->activity()->id(),
                $configuration?->getMapLayer() ?? Configuration::ActivityView($this->translator)->mapLayer(),
                $configuration?->isMapZoomOnScrollEnabled() ?? Configuration::ActivityView($this->translator)->mapZoomOnScroll(),
                $this->translator->trans('There was a problem trying to show the map.')
            );
            $map->addRoute(
                new ActivityRoute(
                    'route-' . $this->Context->activity()->id(),
                    $this->Context->route(),
                    $this->Context->trackdata(),
                    translator: $this->translator,
                    configuration: $this->Context->configuration()
                )
            );

            $this->Content = $map->code();
        }
    }
}
