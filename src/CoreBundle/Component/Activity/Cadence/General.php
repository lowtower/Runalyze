<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Cadence;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * General cadence in rounds per minute
 *
 * @author Hannes Christiansen
 */
class General extends AbstractCadence
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        int $value = 0
    ) {
        parent::__construct($value);
    }

    public function label(): string
    {
        return $this->translator->trans('Cadence');
    }

    /**
     * @codeCoverageIgnore
     */
    public function unitAsString(): string
    {
        return 'rpm';
    }

    /**
     * Explanation for unit
     * @codeCoverageIgnore
     */
    protected function unitExplanation(): string
    {
        return $this->translator->trans('rpm = rotations per minute');
    }

    /**
     * @return string enum
     * @codeCoverageIgnore
     */
    public function formularUnit(): string
    {
        return $this->unitAsString();
    }
}
