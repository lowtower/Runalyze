<?php

namespace Runalyze\Parser\Activity\Common\Data\Pause;

/**
 * @implements \ArrayAccess<int, Pause>
 * @implements \IteratorAggregate<int, Pause>
 */
class PauseCollection implements \Countable, \ArrayAccess, \IteratorAggregate
{
    /**
     * @var Pause[]
     */
    protected $Elements = [];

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
     * @return \ArrayIterator<int, Pause>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->Elements);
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
     * @return Pause
     */
    public function offsetGet($offset): mixed
    {
        return $this->Elements[$offset];
    }

    /**
     * @param int|null $offset
     * @param Pause $value
     *
     * @throws \InvalidArgumentException
     */
    public function offsetSet($offset, $value): void
    {
        if (! ($value instanceof Pause)) {
            throw new \InvalidArgumentException('Pause collection does only accept instances of Pause as elements.');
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
            $this->getElements(),
            fn ($carry, Pause $pause): float => $carry + $pause->getDuration(),
            0
        );
    }

    public function rebase(): void
    {
        $this->Elements = array_values($this->Elements);
    }
}
