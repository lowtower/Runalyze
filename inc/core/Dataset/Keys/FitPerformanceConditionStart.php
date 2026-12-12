<?php

declare(strict_types=1);

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

class FitPerformanceConditionStart extends AbstractKey
{
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::FIT_PERFORMANCE_CONDITION_START;
    }

    public function column(): string
    {
        return 'fit_performance_condition';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Performance Condition') . ' ' . $this->translator->trans('at start') . ' ' . $this->translator->trans('(by file)');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return $this->translator->trans('PC start');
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

    public function stringFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->fitPerformanceConditionStart();
    }

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small';
    }
}
