<?php

declare(strict_types=1);

namespace Runalyze\View\Leaflet;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityMapSettings;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityRoute;
use Runalyze\Model\Route\Entity as RouteEntity;
use Runalyze\Model\Trackdata\Entity as TrackdataEntity;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\LegacyActivityViewSettings;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @deprecated Use ActivityRoute instead.
 */
class Activity extends ActivityRoute
{
    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        string $id,
        RouteEntity $route,
        ?TrackdataEntity $Trackdata = null,
        bool $addIconsAndInfo = true,
        ?TranslatorInterface $translator = null,
        ?RunalyzeConfigurationList $configuration = null
    ) {
        $translator ??= TranslatorRegistry::translator();
        $settings = $configuration instanceof RunalyzeConfigurationList
            ? ActivityMapSettings::fromConfiguration($configuration)
            : new LegacyActivityViewSettings($translator)->mapSettings();

        parent::__construct(
            $id,
            $route,
            $translator,
            $settings,
            $Trackdata,
            $addIconsAndInfo
        );
    }
}
