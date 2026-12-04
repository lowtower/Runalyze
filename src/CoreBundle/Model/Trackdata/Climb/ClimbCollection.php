<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Model\Trackdata\Climb;

use ArrayAccess;
use Countable;
use InvalidArgumentException;
use OutOfBoundsException;

/**
 * @implements ArrayAccess<int, Climb>
 */
class ClimbCollection implements Countable, ArrayAccess
{
    /**
     * @param Climb[] $Elements
     */
    public function __construct(
        protected array $Elements = []
    ) {}

    public function add(Climb $climb): void
    {
        $this->Elements[] = $climb;
    }

    /**
     * @return Climb[]
     */
    public function getElements(): array
    {
        return $this->Elements;
    }

    public function isEmpty(): bool
    {
        return $this->Elements === [];
    }

    public function count(): int
    {
        return count($this->Elements);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->Elements[$offset]);
    }

    /**
     * @throws OutOfBoundsException
     */
    public function offsetGet(mixed $offset): Climb
    {
        if (! $this->offsetExists($offset)) {
            throw new OutOfBoundsException('No climb exists at the requested index.');
        }

        return $this->Elements[$offset];
    }

    /**
     * @throws InvalidArgumentException
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (! $value instanceof Climb) {
            throw new InvalidArgumentException('Climb collection does only accept instances of Climb as elements.');
        }

        if ($offset === null) {
            $this->add($value);
            return;
        }

        $this->Elements[$offset] = $value;
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->Elements[$offset]);
    }
}
