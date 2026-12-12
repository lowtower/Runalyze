<?php

declare(strict_types=1);

namespace Runalyze\View\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Model\Activity;
use Runalyze\Parameter\Application\WeekStart;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Compatibility adapter for legacy activity links.
 */
class Linker extends ActivityLinker
{
    public function __construct(
        Activity\Entity $Activity,
        ?TranslatorInterface $translator = null,
        ?WeekStart $weekStart = null
    ) {
        parent::__construct($Activity, $translator ?? TranslatorRegistry::translator(), $weekStart);
    }
}
