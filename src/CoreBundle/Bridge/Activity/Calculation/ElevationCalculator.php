<?php

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationProfileCalculator;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ElevationMethod;
use Runalyze\Bundle\CoreBundle\Entity\Route;

class ElevationCalculator
{
    protected ElevationMethod $ElevationMethod;

    /**
     * @var int [m]
     */
    protected int $Threshold;

    protected Route $Route;

    public function calculateFor(Route $route, ElevationMethod $method, int $threshold): void
    {
        $this->Route = $route;
        $this->ElevationMethod = $method;
        $this->Threshold = $threshold;

        if ($this->Route->hasElevations()) {
            $calculator = new ElevationProfileCalculator($route->getElevations(), $this->ElevationMethod, $this->Threshold);
            $calculator->calculate();

            $this->setElevationValues($route, $calculator);
        } else {
            $this->setElevationValuesToNull($route);
        }
    }

    protected function setElevationValuesToNull(Route $route): void
    {
        $route->setElevation(0);
        $route->setElevationUp(0);
        $route->setElevationDown(0);
    }

    protected function setElevationValues(Route $route, ElevationProfileCalculator $calculator): void
    {
        $route->setElevation($calculator->totalElevation());
        $route->setElevationUp($calculator->elevationUp());
        $route->setElevationDown($calculator->elevationDown());
    }
}
