<?php

declare(strict_types=1);

/**
 * This file contains class::General
 * @package Runalyze\Data\Cadence
 */

namespace Runalyze\Data\Cadence;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * General cadence in rounds per minute
 *
 * @author Hannes Christiansen
 * @package Runalyze\Data\Cadence
 */
class General extends AbstractCadence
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
     * @codeCoverageIgnore
     */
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
