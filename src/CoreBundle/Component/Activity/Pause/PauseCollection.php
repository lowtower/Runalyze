<?php

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Pause;

use ArrayAccess;
use ArrayIterator;
use Countable;
use InvalidArgumentException;
use IteratorAggregate;

/**
 * @implements ArrayAccess<int, Pause>
 * @implements IteratorAggregate<int, Pause>
 */
final class PauseCollection implements ArrayAccess, Countable, IteratorAggregate
{
    /**
     * @var Pause[]
     */
    private array $Elements = [];

    /**
     * @param Pause[] $elements
     */
    public function __construct(array $elements = [])
    {
        foreach ($elements as $offset => $value) {
            $this->offsetSet($offset, $value);
        }
    }

    public function __clone()
    {
        foreach ($this->Elements as $i => $element) {
            $this->Elements[$i] = clone $element;
        }
    }

    /**
     * @return ArrayIterator<int, Pause>
     */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->Elements);
    }

    public function add(Pause $pause): void
    {
        $this->Elements[] = $pause;
    }

    /**
     * @return Pause[]
     */
    public function getElements(): array
    {
        return $this->Elements;
    }

    public function isEmpty(): bool
    {
        return $this->Elements === [];
    }

    public function clear(): void
    {
        $this->Elements = [];
    }

    public function count(): int
    {
        return count($this->Elements);
    }

    public function offsetExists($offset): bool
    {
        return isset($this->Elements[$offset]);
    }

    /**
     * @param int $offset
     */
    public function offsetGet($offset): Pause
    {
        return $this->Elements[$offset];
    }

    /**
     * @param int|null $offset
     * @param Pause $value
     *
     * @throws InvalidArgumentException
     */
    public function offsetSet($offset, $value): void
    {
        if (! ($value instanceof Pause)) {
            throw new InvalidArgumentException('Pause collection does only accept instances of Pause as elements.');
        }

        if ($offset === null) {
            $this->Elements[] = $value;
        } else {
            $this->Elements[$offset] = $value;
        }
    }

    public function offsetUnset($offset): void
    {
        unset($this->Elements[$offset]);
    }

    public function getTotalDuration(): float
    {
        return array_reduce(
            $this->Elements,
            static fn (float $carry, Pause $pause): float => $carry + $pause->getDuration(),
            0.0
        );
    }

    public function rebase(): void
    {
        $this->Elements = array_values($this->Elements);
    }
}
