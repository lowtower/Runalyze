<?php

declare(strict_types=1);

/**
 * This file contains class::FitPerformanceCondition
 * @package Runalyze\Dataset\Keys
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

/**
 * Dataset key: FitPerformanceCondition
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class FitPerformanceCondition extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::FIT_PERFORMANCE_CONDITION;
    }

    /**
     * Database key
     */
    public function column(): array
    {
        return ['fit_performance_condition', 'fit_performance_condition_end'];
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Performance Condition') . ' ' . $this->translator->trans('(by file)');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return $this->translator->trans('PC');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans(
            'The performance condition is an assessment, detected by some Garmin devices, '
            . 'of your ability to perform compared to your average fitness level.'
        );
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->fitPerformanceCondition();
    }

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small';
    }
}
