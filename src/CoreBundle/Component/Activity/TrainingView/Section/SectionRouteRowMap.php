<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute;
use Runalyze\Bundle\CoreBundle\Component\Map\Map;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

/**
 * Row: Map
 *
 * @author Hannes Christiansen
 */
class SectionRouteRowMap extends TrainingViewSectionRowFullwidth
{
    public function __construct(
        ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator
    ) {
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

            $this->Map = new Markup($map->code(), 'UTF-8');
        }
    }
}
