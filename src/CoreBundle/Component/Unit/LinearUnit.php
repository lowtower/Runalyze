<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Unit;

/**
 * Unit without own class: value = factor * base value + offset
 */
final readonly class LinearUnit implements FormattableUnitInterface
{
    public function __construct(
        private string $appendix = '',
        private float $factor = 1.0,
        private ?int $decimals = null,
        private float $offset = 0.0
    ) {}

    public function getAppendix(): string
    {
        return $this->appendix;
    }

    public function fromBaseUnit(float $valueInBaseUnit): float
    {
        return $valueInBaseUnit * $this->factor + $this->offset;
    }

    public function toBaseUnit(float $valueInThisUnit): float
    {
        return ($valueInThisUnit - $this->offset) / $this->factor;
    }

    public function getDecimals(): ?int
    {
        return $this->decimals;
    }
}
