<?php

declare(strict_types=1);

/**
 * This file contains class::Duration
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

/**
 * Dataset key: Duration
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class ElapsedTime extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::ELAPSED_TIME;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'elapsed_time';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Elapsed time');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans('Elapsed time is the difference between end and start of your activity including pauses.');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->elapsedTime();
    }

    /**
     * @return int see \Runalyze\Dataset\SummaryMode for enum
     */
    public function summaryMode(): int
    {
        return SummaryMode::SUM;
    }
}
