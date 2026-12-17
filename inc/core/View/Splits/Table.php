<?php

declare(strict_types=1);

namespace Runalyze\View\Splits;

use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\SplitTable;
use Runalyze\Configuration;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceUnit;
use Runalyze\Metrics\Velocity\Unit\SecondsPerKilometer;
use Runalyze\Model\Activity\Splits\Entity;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Compatibility adapter for callers that still use legacy configuration.
 */
class Table extends SplitTable
{
    public function __construct(
        Entity $Splits,
        AbstractPaceUnit $paceUnit = new SecondsPerKilometer(),
        ?TranslatorInterface $translator = null,
        ?DistanceUnitSystem $distanceUnit = null
    ) {
        $translator ??= TranslatorRegistry::translator();
        parent::__construct($Splits, $paceUnit, $translator, $distanceUnit ?? Configuration::General($translator)->distanceUnitSystem());
    }
}
