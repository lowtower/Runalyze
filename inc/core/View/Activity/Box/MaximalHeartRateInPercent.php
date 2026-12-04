<?php

declare(strict_types=1);

/**
 * This file contains class::MaximalHeartRateInPercent
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Activity\HeartRate;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Icon;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for maximal heart rate
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Box
 */
class MaximalHeartRateInPercent extends MaximalHeartRate
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        HeartRate $heartRate,
        bool $addWarningIfMaximalHeartRateIsExceeded = false,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($heartRate, $this->translator);

        if ($addWarningIfMaximalHeartRateIsExceeded) {
            $this->addWarningIfMaximalHeartRateIsExceeded($heartRate);
        }
    }

    protected function value(HeartRate $heartRate): string
    {
        if ($heartRate->inBPM() > 0 && $heartRate->canShowInHRmax()) {
            return (string) $heartRate->inPercent();
        }

        return '-';
    }

    protected function unit(): string
    {
        return '&#37;';
    }

    public function addWarningIfMaximalHeartRateIsExceeded(HeartRate $heartRate): void
    {
        if ($heartRate->canShowInHRmax() && $heartRate->inPercent() > 100) {
            // TODO: Using 'minus' is currently a dirty hack to color this icon
            $Icon = new Icon('fa-exclamation-circle minus');
            $Icon->setTooltip(
                $this->translator->trans('This value exceeds your entered maximal heart rate.') . '<br>'
                . $this->translator->trans('Please adjust your maximal heart rate.')
            );

            $this->setIcon($Icon->code());
        }
    }
}
