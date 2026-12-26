<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

class Select extends Parameter
{
    /**
     * @param array<int|string, string> $options labels by value
     */
    public function __construct(
        private readonly string $default,
        private readonly array $options
    ) {
        parent::__construct($default);
    }

    /**
     * An unknown option is replaced by the default value.
     */
    public function set(mixed $value): void
    {
        parent::set(array_key_exists((string) $value, $this->options) ? $value : $this->default);
    }

    public function valueAsLongString(): string
    {
        return $this->options[$this->value()];
    }

    /**
     * @return array<int|string, string>
     */
    public function options(): array
    {
        return $this->options;
    }
}
