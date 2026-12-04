<?php

/**
 * This file contains class::MaximalHeartRate
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Activity\HeartRate;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for maximal heart rate
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Box
 */
abstract class MaximalHeartRate extends AbstractBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        HeartRate $heartRate,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(
            $this->value($heartRate),
            $this->unit(),
            $this->label()
        );
    }

    /**
     * @return string
     */
    abstract protected function value(HeartRate $heartRate);

    /**
     * @return string
     */
    abstract protected function unit();

    /**
     * @return string
     */
    protected function label()
    {
        return $this->translator->trans('max.') . ' ' . $this->translator->trans('Heart rate');
    }
}
