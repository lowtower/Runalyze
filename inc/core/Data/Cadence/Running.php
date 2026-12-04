<?php

declare(strict_types=1);

/**
 * This file contains class::Running
 * @package Runalyze\Data\Cadence
 */

namespace Runalyze\Data\Cadence;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Cadence for running in steps per minute
 *
 * @author Hannes Christiansen
 * @package Runalyze\Data\Cadence
 */
class Running extends AbstractCadence
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        int $value = 0,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($value);
    }

    /**
     * Factor for manipulating value
     */
    #[\Override]
    protected float $Factor = 2.0;

    /**
     * @codeCoverageIgnore
     */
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
