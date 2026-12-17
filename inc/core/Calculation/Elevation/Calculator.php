<?php

declare(strict_types=1);

namespace Runalyze\Calculation\Elevation;

use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationProfileCalculator;
use Runalyze\Configuration;
use Runalyze\Parameter\Application\ElevationMethod;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Compatibility boundary for callers that still rely on legacy configuration.
 */
class Calculator extends ElevationProfileCalculator
{
    /**
     * @param array<mixed> $ElevationPoints
     */
    public function __construct(
        array $ElevationPoints,
        ?ElevationMethod $Method = null,
        ?int $Threshold = null,
        ?TranslatorInterface $translator = null
    ) {
        parent::__construct(
            $ElevationPoints,
            $Method ?? Configuration::ActivityView($translator ?? TranslatorRegistry::translator())->elevationMethod(),
            $Threshold ?? Configuration::ActivityView($translator ?? TranslatorRegistry::translator())->elevationMinDiff()
        );
    }
}
