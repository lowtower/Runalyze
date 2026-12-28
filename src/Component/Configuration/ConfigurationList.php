<?php

declare(strict_types=1);

namespace App\Component\Configuration;

use App\Component\VariablesContainerTrait;

class ConfigurationList
{
    use VariablesContainerTrait;

    /**
     * @param array<string, mixed> $variables
     */
    public function __construct(array $variables)
    {
        $this->Variables = $variables;
    }

    /**
     * @param array<string, mixed> $variables
     */
    public function mergeWith(array $variables): void
    {
        $this->Variables = array_merge($this->Variables, $variables);
    }
}
