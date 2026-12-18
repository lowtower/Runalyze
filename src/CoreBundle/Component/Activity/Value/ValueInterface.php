<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Value;

/**
 * Interface for any value
 *
 * @author Hannes Christiansen <hannes@runalyze.de>
 */
interface ValueInterface
{
    public function label(): string;

    public function unit(): string;

    public function set(mixed $value): self;

    public function value(): mixed;

    public function string(bool $withUnit = true): string;
}
