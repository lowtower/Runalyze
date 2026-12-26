<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\Value\HeartRate;

/**
 * Boxed value for maximal heart rate
 *
 * @author Hannes Christiansen
 */
class MaximalHeartRateInBPM extends MaximalHeartRate
{
    protected function value(HeartRate $heartRate): string
    {
        if ($heartRate->inBPM() > 0) {
            return (string) $heartRate->inBPM();
        }

        return '-';
    }

    protected function unit(): string
    {
        return 'bpm';
    }
}
