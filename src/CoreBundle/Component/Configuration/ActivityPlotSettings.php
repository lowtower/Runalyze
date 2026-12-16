<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use Runalyze\Parameter\Application\ActivityPlotPrecision;

interface ActivityPlotSettings
{
    public function getPlotPrecision(): ActivityPlotPrecision;

    public function usesTimeAsXAxis(): bool;
}
