<?php

/**
 * This file contains class::ActivityPlotPrecision
 * @package Runalyze\Parameter\Application
 */

namespace Runalyze\Parameter\Application;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity plot precision
 * @author Hannes Christiansen
 * @package Runalyze\Parameter\Application
 */
class ActivityPlotPrecision extends \Runalyze\Parameter\Select
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct('200points', [
            'options' => [
                '50m' => $this->translator->trans('every 50m a data point'),
                '100m' => $this->translator->trans('every 100m a data point'),
                '200m' => $this->translator->trans('every 200m a data point'),
                '500m' => $this->translator->trans('every 500m a data point'),
                '50points' => $this->translator->trans('max. 50 data points'),
                '100points' => $this->translator->trans('max. 100 data points'),
                '200points' => $this->translator->trans('max. 200 data points (recommended)'),
                '300points' => $this->translator->trans('max. 300 data points'),
                '400points' => $this->translator->trans('max. 400 data points'),
                '500points' => $this->translator->trans('max. 500 data points'),
                '750points' => $this->translator->trans('max. 750 data points'),
                '1000points' => $this->translator->trans('max. 1000 data points'),
            ],
        ]);
    }

    /**
     * Break by distance?
     */
    public function byDistance(): bool
    {
        return str_ends_with($this->value(), 'm');
    }

    /**
     * Distance in m
     */
    public function distanceStep(): int
    {
        return (int) substr($this->value(), 0, -1);
    }

    /**
     * Break by number of points?
     */
    public function byPoints(): bool
    {
        return str_ends_with($this->value(), 'points');
    }

    public function numberOfPoints(): int
    {
        return (int) substr($this->value(), 0, -6);
    }
}
