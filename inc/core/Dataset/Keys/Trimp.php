<?php

declare(strict_types=1);

/**
 * This file contains class::Trimp
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

/**
 * Dataset key: Trimp
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Trimp extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::TRIMP;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'trimp';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('TRIMP');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans(
            'Trimp values are colored based on their value, '
            . 'slightly transparent for low values and dark red for high values.'
        );
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->trimp();
    }

    /**
     * @return int see \Runalyze\Dataset\SummaryMode for enum
     */
    public function summaryMode(): int
    {
        return SummaryMode::SUM;
    }
}
