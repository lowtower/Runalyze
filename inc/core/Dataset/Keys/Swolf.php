<?php

declare(strict_types=1);

/**
 * This file contains class::Swolf
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

/**
 * Dataset key: Swolf
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Swolf extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::SWOLF;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'swolf';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Swolf');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        return (string) $context->activity()
            ->swolf();
    }

    /**
     * @return int see \Runalyze\Dataset\SummaryMode for enum
     */
    public function summaryMode(): int
    {
        return SummaryMode::AVG;
    }
}
