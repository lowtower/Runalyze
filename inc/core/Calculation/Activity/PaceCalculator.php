<?php

declare(strict_types=1);

/**
 * This file contains class::PaceCalculator
 * @package Runalyze\Calculation\Activity
 */

namespace Runalyze\Calculation\Activity;

use Runalyze\Model\Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Calculate pace array
 *
 * This pace calculator is a simple application of the PaceSmoother class.
 * To ensure a smooth pace for bad gps data, provided for example by Runtastic,
 * the smoother does move at least 1m at each step.
 *
 * @author Hannes Christiansen
 * @package Runalyze\Calculation\Activity
 */
class PaceCalculator
{
    /**
     * @var \Runalyze\Calculation\Activity\PaceSmoother
     */
    protected $Smoother;

    /**
     * @var array
     */
    protected $Pace = [];

    private readonly TranslatorInterface $translator;

    /**
     * Calculate pace array
     */
    public function __construct(
        Trackdata\Entity $trackdata,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        if ($trackdata->has(Trackdata\Entity::TIME) && $trackdata->has(Trackdata\Entity::DISTANCE)) {
            $this->Smoother = new PaceSmoother($trackdata, true, $this->translator);
        }
    }

    /**
     * Calculate pace array
     * @return array
     */
    public function calculate()
    {
        if ($this->Smoother !== null) {
            $this->Pace = $this->Smoother->smooth(0.001, PaceSmoother::MODE_DISTANCE);
        }

        return $this->Pace;
    }

    /**
     * @return array
     */
    public function result()
    {
        return $this->Pace;
    }
}
