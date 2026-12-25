<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

class Parameter
{
    private mixed $value;

    public function __construct(mixed $value)
    {
        $this->set($value);
    }

    public function set(mixed $value): void
    {
        $this->value = $value;
    }

    final public function value(): mixed
    {
        return $this->value;
    }

    public function valueAsString(): string
    {
        return (string) $this->value;
    }
}
