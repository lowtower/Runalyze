<?php

declare(strict_types=1);

/**
 * This file contains class::SectionRouteRowMap
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute;
use Runalyze\Bundle\CoreBundle\Component\Map\Map;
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
        ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context);
    }

    protected function setContent(): void
    {
        $this->id = 'training-map';

        if ($this->Context->hasRoute() && $this->Context->route()->hasPositionData() && ! $this->Context->hideMap()) {
            $settings = $this->Context->activityMapSettings();

            $map = new Map(
                'map-' . $this->Context->activity()->id(),
                $settings->layer,
                $settings->zoomOnScroll,
                $this->translator->trans('There was a problem trying to show the map.')
            );
            $map->addRoute(
                new ActivityRoute(
                    'route-' . $this->Context->activity()->id(),
                    $this->Context->route(),
                    $this->translator,
                    $settings,
                    $this->Context->trackdata()
                )
            );

            $this->Content = $map->code();
        }
    }
}
