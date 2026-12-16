<?php

declare(strict_types=1);

namespace Runalyze\Configuration;

use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Parameter;

class Handle
{
    protected int $reloadFlag = ReloadFlag::NONE;

    public function __construct(
        protected string $Key,
        protected Parameter $Parameter
    ) {}

    final public function key(): string
    {
        return $this->Key;
    }

    final public function object(): Parameter
    {
        return $this->Parameter;
    }

    final public function value(): mixed
    {
        return $this->Parameter->value();
    }

    final public function setReloadFlag(int $flag): void
    {
        $this->reloadFlag = $flag;
    }

    final public function reloadFlag(): int
    {
        return $this->reloadFlag;
    }
}
