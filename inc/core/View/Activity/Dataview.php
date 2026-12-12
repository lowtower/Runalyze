<?php

declare(strict_types=1);

namespace Runalyze\View\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Model\Activity;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Compatibility adapter for legacy activity views.
 */
class Dataview extends ActivityDataview
{
    public function __construct(
        Activity\Entity $Activity,
        ?TranslatorInterface $translator = null,
        ?RunalyzeConfigurationList $configuration = null
    ) {
        $translator ??= TranslatorRegistry::translator();

        parent::__construct(
            $Activity,
            $translator,
            $configuration instanceof RunalyzeConfigurationList
                ? new AccountActivityViewSettings($configuration)
                : new LegacyActivityViewSettings($translator)
        );
    }
}
