<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\HeartRate;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for maximal heart rate
 *
 * @author Hannes Christiansen
 */
abstract class MaximalHeartRate extends AbstractBox
{
    public function __construct(
        HeartRate $heartRate,
        protected readonly TranslatorInterface $translator
    ) {
        parent::__construct(
            $this->value($heartRate),
            $this->unit(),
            $this->label()
        );
    }

    abstract protected function value(HeartRate $heartRate): string;

    abstract protected function unit(): string;

    protected function label(): string
    {
        return $this->translator->trans('max.') . ' ' . $this->translator->trans('Heart rate');
    }
}
