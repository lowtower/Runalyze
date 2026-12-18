<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Cadence;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Cadence for running in steps per minute
 *
 * @author Hannes Christiansen
 */
class Running extends AbstractCadence
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        int $value = 0
    ) {
        parent::__construct($value);
    }

    /**
     * Factor for manipulating value
     */
    #[\Override]
    protected float $Factor = 2.0;

    public function label(): string
    {
        return $this->translator->trans('Cadence (running)');
    }

    /**
     * @codeCoverageIgnore
     */
    public function unitAsString(): string
    {
        return 'spm';
    }

    /**
     * Explanation for unit
     * @codeCoverageIgnore
     */
    protected function unitExplanation(): string
    {
        return $this->translator->trans('spm = steps per minute');
    }

    /**
     * @codeCoverageIgnore
     */
    public function formularUnit(): string
    {
        return $this->unitAsString();
    }
}
