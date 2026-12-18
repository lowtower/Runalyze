<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity plot precision
 * @author Hannes Christiansen
 */
class ActivityPlotPrecision extends Select
{
    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct('200points', [
            'options' => [
                '50m' => $translator->trans('every 50m a data point'),
                '100m' => $translator->trans('every 100m a data point'),
                '200m' => $translator->trans('every 200m a data point'),
                '500m' => $translator->trans('every 500m a data point'),
                '50points' => $translator->trans('max. 50 data points'),
                '100points' => $translator->trans('max. 100 data points'),
                '200points' => $translator->trans('max. 200 data points (recommended)'),
                '300points' => $translator->trans('max. 300 data points'),
                '400points' => $translator->trans('max. 400 data points'),
                '500points' => $translator->trans('max. 500 data points'),
                '750points' => $translator->trans('max. 750 data points'),
                '1000points' => $translator->trans('max. 1000 data points'),
            ],
        ]);
    }

    /**
     * Break by distance?
     */
    public function byDistance(): bool
    {
        return str_ends_with($this->valueAsString(), 'm');
    }

    /**
     * Distance in m
     */
    public function distanceStep(): int
    {
        return (int) substr($this->valueAsString(), 0, -1);
    }

    /**
     * Break by number of points?
     */
    public function byPoints(): bool
    {
        return str_ends_with($this->valueAsString(), 'points');
    }

    public function numberOfPoints(): int
    {
        return (int) substr($this->valueAsString(), 0, -6);
    }
}
