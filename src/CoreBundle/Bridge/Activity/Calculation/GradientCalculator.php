<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Calculation\Math\MovingAverage\Kernel\AbstractKernel;
use Runalyze\Calculation\Route\Gradient;

class GradientCalculator
{
    public function calculateFor(Trackdata $trackData, Route $route, AbstractKernel $kernel): void
    {
        $elevations = $route->getElevations();
        $distances = $trackData->getDistance();

        if ($elevations === null || $distances === null || $distances === []) {
            $trackData->setGradient();

            return;
        }

        $gradient = new Gradient($elevations, $distances);
        $gradient->setMovingAverageKernel($kernel);
        $gradient->calculate();

        $trackData->setGradient($gradient->getSeries());
    }
}
