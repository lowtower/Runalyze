<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Data;

interface LoopableSeries
{
    public function num(): int;

    public function at(int $index, string $key): mixed;

    /**
     * @throws \InvalidArgumentException
     */
    public function get(string $key): mixed;

    /**
     * @throws \InvalidArgumentException
     */
    public function has(string $key): bool;
}
