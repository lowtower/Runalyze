<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\HeartRate;
use Runalyze\View\Icon;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for maximal heart rate
 *
 * @author Hannes Christiansen
 */
class MaximalHeartRateInPercent extends MaximalHeartRate
{
    public function __construct(
        HeartRate $heartRate,
        bool $addWarningIfMaximalHeartRateIsExceeded,
        TranslatorInterface $translator
    ) {
        parent::__construct($heartRate, $translator);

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
