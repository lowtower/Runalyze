<?php

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Round;

use ArrayAccess;
use ArrayIterator;
use Countable;
use InvalidArgumentException;
use IteratorAggregate;

/**
 * @implements ArrayAccess<int, Round>
 * @implements IteratorAggregate<int, Round>
 */
final class RoundCollection implements ArrayAccess, Countable, IteratorAggregate
{
    /**
     * @var Round[]
     */
    private array $Elements = [];

    /**
     * @param Round[] $elements
     */
    public function __construct(array $elements = [])
    {
        foreach ($elements as $offset => $value) {
            $this->offsetSet($offset, $value);
        }
    }

    /**
     * @param string $string rounds as they are stored, e.g. "W1.000|5:00-0.400|1:20-R0.200|1:00"
     */
    public static function fromString(string $string): self
    {
        return new self(trim($string) === '' ? [] : array_map(Round::fromString(...), explode('-', $string)));
    }

    public function toString(): string
    {
        return implode('-', array_map(static fn (Round $round): string => $round->toString(), $this->Elements));
    }

    public function __clone()
    {
        foreach ($this->Elements as $i => $element) {
            $this->Elements[$i] = clone $element;
        }
    }

    public function clear(): void
    {
        $this->Elements = [];
    }

    public function add(Round $round): void
    {
        $this->Elements[] = $round;
    }

    /**
     * @return Round[]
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

    public function offsetExists($offset): bool
    {
        return isset($this->Elements[$offset]);
    }

    /**
     * @param int $offset
     */
    public function offsetGet($offset): Round
    {
        return $this->Elements[$offset];
    }

    /**
     * @param int|null $offset
     * @param Round $value
     *
     * @throws InvalidArgumentException
     */
    public function offsetSet($offset, $value): void
    {
        if (! ($value instanceof Round)) {
            throw new InvalidArgumentException('Round collection does only accept instances of Round as elements.');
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

    /**
     * @return ArrayIterator<int, Round>
     */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->Elements);
    }

    public function getTotalDuration(): float
    {
        return array_reduce(
            $this->Elements,
            static fn (float $carry, Round $round): float => $carry + $round->getDuration(),
            0.0
        );
    }

    public function getTotalDistance(): float
    {
        return array_reduce(
            $this->Elements,
            fn (float $carry, Round $round): float => $carry + $round->getDistance(),
            0.0
        );
    }

    public function roundDurations(): void
    {
        foreach ($this->Elements as $round) {
            $round->roundDuration();
        }
    }

    public function isEqualTo(self $other): bool
    {
        if ($this->count() !== $other->count()) {
            return false;
        }

        return array_all($this->Elements, static fn (Round $round, int $key): bool => $round->isEqualTo($other[$key]));
    }

    /**
     * Checks if the rounds has at least 3 same interval-laps.
     * this will not check if a lap has the time interval or recovery, it checks only if the duration or distance is the same.
     *
     * Example for 3 interval laps (1, 3, 5) with 2:30min running and 1:30min recovery: 0=441, 1=150, 2=90, 3=150, 4=90, 5=150, 6=462...
     * Loop and the checked laps in one loop:
     * 1. 0=441, 1=150, 2=90   =>  -
     * 2. 1=150, 2=90,  3=150  => +1
     * 3. 2=90,  3=150, 4=90   => +1
     * 4. 3=150, 4=90,  5=150  => +1
     * 5. 4=90,  5=150, 6=462  =>  - ...
     */
    public function hasIntervalRounds(): bool
    {
        $intDetect = 3;
        $precS = 1; // round duration/seconds
        $precD = 2; // round distance/km

        if ($this->count() >= $intDetect) {
            $intCount = 0;

            // iterate over all rounds and check if distance or duration of the next-next is the same value
            for ($i = 0; $i < count($this->Elements) - 2; $i++) {
                // i do ignore the round-active-flag...
                $thisR = $this->Elements[$i];      // current/this lap
                $nextR1 = $this->Elements[$i + 1]; // next lap
                $nextR2 = $this->Elements[$i + 2]; // next-next lap
                // first check: we not in auto laping (=duration or distance is always the same for every lap)
                // second check: if the next-next is the same (duration or distance)
                if ((round($thisR->getDuration(), $precS) !== round($nextR1->getDuration(), $precS)
                        && round($thisR->getDistance(), $precD) !== round($nextR1->getDistance(), $precD))
                    && (round($thisR->getDuration(), $precS) === round($nextR2->getDuration(), $precS)
                        || round($thisR->getDistance(), $precD) === round($nextR2->getDistance(), $precD))
                ) {
                    $intCount++;
                    if ($intCount === $intDetect) {
                        // if we found 3x consensus we have at least 3 same (interval-)laps with min 2 same (recovery-)lap
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function hasActiveRounds(int $minimum = 1): bool
    {
        return count(array_filter($this->Elements, static fn (Round $round): bool => $round->isActive())) >= $minimum;
    }

    public function hasActiveAndInactiveRounds(): bool
    {
        return $this->hasActiveRounds() && $this->hasInactiveRounds();
    }

    public function withoutEmptyRounds(): self
    {
        return new self(array_values(array_filter(
            $this->Elements,
            static fn (Round $round): bool => $round->getDistance() > 0 || $round->getDuration() > 0
        )));
    }

    public function hasInactiveRounds(): bool
    {
        return array_any($this->Elements, static fn (Round $round): bool => ! $round->isActive());
    }
}
