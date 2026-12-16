<?php

/**
 * This file contains class::Handle
 * @package Runalyze\Configuration
 */

namespace Runalyze\Configuration;

use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Parameter;

/**
 * Configuration handle
 * @author Hannes Christiansen
 * @package Runalyze\Configuration
 */
class Handle
{
    /**
     * Onchange reload flag
     * @var mixed enum
     */
    protected $OnchangeReloadFlag = '';

    /**
     * Construct
     */
    public function __construct(
        protected string $Key,
        /**
         * Parameter
         */
        protected Parameter $Parameter
    ) {}

    final public function key(): string
    {
        return $this->Key;
    }

    /**
     * Parameter object
     */
    final public function object(): \Runalyze\Parameter
    {
        return $this->Parameter;
    }

    final public function value(): mixed
    {
        return $this->Parameter->value();
    }

    final public function registerOnchangeFlag(string $flag): void
    {
        $this->OnchangeReloadFlag = $flag;
    }

    final public function reloadFlag(): int
    {
        return $this->OnchangeReloadFlag === '' ? ReloadFlag::NONE : (int) $this->OnchangeReloadFlag;
    }
}
