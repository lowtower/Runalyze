<?php

declare(strict_types=1);

/**
 * This file contains class::RPE
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

/**
 * Dataset key: RPE
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class RPE extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::RPE;
    }

    public function isInDatabase(): bool
    {
        return true;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'rpe';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('RPE');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans('Rating of Perceived Exertion or Borg scale, a scale devised to show perceived exertion during exercise');
    }

    /**
     * Get string to display this dataset value
     * @return string
     */
    public function stringFor(DatasetContext $context): int|string|null
    {
        return $context->dataview()
            ->rpe();
    }

    /**
     * @return int see \Runalyze\Dataset\SummaryMode for enum
     */
    public function summaryMode(): int
    {
        return SummaryMode::NO;
    }
}
