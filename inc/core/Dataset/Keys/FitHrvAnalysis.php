<?php

declare(strict_types=1);

/**
 * This file contains class::FitHrvAnalysis
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

/**
 * Dataset key: FitHrvAnalysis
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class FitHrvAnalysis extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::FIT_HRV_ANALYSIS;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'fit_hrv_analysis';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('HRV score') . ' ' . $this->translator->trans('(by file)');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return $this->translator->trans('HRV');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans(
            'Garmin calculates some HRV score within the first 12 minutes of '
            . 'every activity. The value - probably the recovery time in minutes - '
            . 'is display as a colored marker, green for low values and red for high values. '
            . 'Garmin shows this value as recovery status.'
        );
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->fitHRVscore();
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
}
