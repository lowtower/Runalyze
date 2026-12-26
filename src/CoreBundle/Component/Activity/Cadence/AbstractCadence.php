<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Cadence;

use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;

/**
 * Abstract class for cadence
 *
 * @author Hannes Christiansen
 */
abstract class AbstractCadence
{
    /**
     * @param int $value
     */
    protected int $Value = 0;

    /**
     * Factor for manipulating value
     */
    protected float $Factor = 1.0;

    public function __construct(int $value = 0)
    {
        $this->Value = (int) round($this->Factor * $value);
    }

    final public function value(): int
    {
        return $this->Value;
    }

    /**
     * @codeCoverageIgnore
     */
    final public function asString(): string
    {
        return $this->Value . "\u{A0}" . $this->unitAsString();
    }

    /**
     * @codeCoverageIgnore
     */
    final public function asStringWithTooltip(): string
    {
        return TooltipRenderer::wrap($this->asString(), $this->Value . ' ' . $this->unitExplanation());
    }

    /**
     * As string with tooltip
     * @codeCoverageIgnore
     */
    final public function unitAsStringWithTooltip(): string
    {
        return TooltipRenderer::wrap($this->unitAsString(), $this->unitExplanation());
    }

    /**
     * @param array<array-key, int|null> $array
     * @param-out array<array-key, float|null> $array
     */
    final public function manipulateArray(array &$array): void
    {
        $array = array_map($this->useFactor(...), $array);
    }

    /**
     * Change value by internal factor, null values (gaps) are passed through
     */
    final public function useFactor(?int $value): ?float
    {
        if ($value === null) {
            return null;
        }

        return $this->Factor * $value;
    }

    /**
     * @codeCoverageIgnore
     */
    abstract public function label(): string;

    /**
     * @codeCoverageIgnore
     */
    abstract public function unitAsString(): string;

    /**
     * Explanation for unit
     * @codeCoverageIgnore
     */
    abstract protected function unitExplanation(): string;

    /**
     * @codeCoverageIgnore
     */
    abstract public function formularUnit(): string;
}
