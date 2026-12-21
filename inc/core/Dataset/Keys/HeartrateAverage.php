<?php

declare(strict_types=1);

/**
 * This file contains class::HeartrateAverage
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\HeartRate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

/**
 * Dataset key: HeartrateAverage
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class HeartrateAverage extends AbstractKey
{
    // default bound for heart-rate if no user/Athlete configuration exists
    public const int HR_MIN = 40;

    public const int HR_MAX = 220;

    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::HEARTRATE_AVG;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'pulse_avg';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('avg.') . ' ' . $this->translator->trans('Heart rate');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return $this->translator->trans('avg.') . ' ' . $this->translator->trans('HR');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        if ($context->activity()->hrAvg() > 0) {
            return $context->dataview()
                ->hrAvg()
                ->string();
        }

        return '';
    }

    /**
     * @return int see \Runalyze\Dataset\SummaryMode for enum
     */
    public function summaryMode(): int
    {
        return SummaryMode::AVG;
    }

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small';
    }

    /**
     * @codeCoverageIgnore
     */
    public function defaultCssStyle(): string
    {
        return 'font-style:italic;';
    }

    /**
     * returns a value dependend CSS class and style.
     * #TSC
     * @return array{class: ?string, style: string}|null with key "class" and "style"
     */
    public function valueDependendCssStyle(DatasetContext $context): ?array
    {
        return self::hrBarCssStyle($context->dataview()->hrAvg());
    }

    /**
     * @return array{class: ?string, style: string}|null
     */
    public static function hrBarCssStyle(?HeartRate $hr, ?string $class = 'bar gray'): ?array
    {
        if (! $hr instanceof HeartRate) {
            return null;
        }

        $hrBpm = $hr->inBPM();
        if ($hrBpm === null || $hrBpm <= 0) {
            return null;
        }

        $hrMin = $hr->getHRrest() ?: self::HR_MIN;
        $hrMax = $hr->getHRmax() ?: self::HR_MAX;
        if ($hrMax <= $hrMin) {
            return null;
        }

        $percentage = round(100 * ($hrBpm - $hrMin) / ($hrMax - $hrMin));

        return [
            'class' => $class,
            'style' => '--perc: ' . $percentage . '%;',
        ];
    }
}
