<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

class FloatingPoint extends Parameter
{
    public function __construct(
        ?float $value,
        private readonly ?float $min = null,
        private readonly ?float $max = null,
        private readonly bool $nullable = false
    ) {
        parent::__construct($value);
    }

    public function setFromString(string $value): void
    {
        $this->set($value === '' ? null : (float) str_replace(',', '.', $value));
    }

    public function set(mixed $value): void
    {
        if ($value !== null || ! $this->nullable) {
            $value = (float) $value;
            $value = max($value, $this->min ?? $value);
            $value = min($value, $this->max ?? $value);
        }

        parent::set($value);
    }
}
