<?php

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Calculation\Elevation\Calculator;
use Runalyze\Parameter\Application\ElevationMethod;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class ElevationCalculator
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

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
            $calculator = new Calculator($route->getElevations(), $this->ElevationMethod, $this->Threshold, $this->translator);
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

    protected function setElevationValues(Route $route, Calculator $calculator): void
    {
        $route->setElevation($calculator->totalElevation());
        $route->setElevationUp($calculator->elevationUp());
        $route->setElevationDown($calculator->elevationDown());
    }
}
