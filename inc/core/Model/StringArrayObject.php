<?php

/**
 * This file contains class::StringObject
 * @package Runalyze\Model
 */

namespace Runalyze\Model;

use JsonException;

/**
 * Abstract string array object
 *
 * A string object represents a complete object consisting mainly of an array
 * that can be created by strings and be saved as string.
 *
 * @author Hannes Christiansen
 * @package Runalyze\Model
 */
abstract class StringArrayObject extends StringObject
{
    /**
     * Single elements
     * @var mixed
     */
    protected $Elements = [];

    /**
     * Construct
     * @param array<int, mixed>|string|null $data string or array
     */
    public function __construct(string|array|null $data = '')
    {
        if (is_array($data)) {
            $this->fromArray($data);
        } elseif (! empty($data)) {
            parent::__construct($data);
        }
    }

    /**
     * @param array<int, mixed> $data array of elements
     */
    public function fromArray(array $data): void
    {
        $this->Elements = $data;
    }

    /**
     * @return array<int, mixed>
     */
    public function asArray(): array
    {
        return $this->Elements;
    }

    public function fromString(string $string): void
    {
        $json = json_decode($string, true);

        if (is_array($json)) {
            $this->fromArray($json);
        } else {
            $this->clear();
        }
    }

    /**
     * @throws JsonException if the elements cannot be encoded
     */
    public function asString(): string
    {
        if ($this->isEmpty()) {
            return '';
        }

        return json_encode($this->asArray(), JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }

    public function clear(): void
    {
        $this->Elements = [];
    }

    /**
     * Number of pauses
     */
    public function num(): int
    {
        return count($this->Elements);
    }

    public function isEmpty(): bool
    {
        return $this->num() === 0;
    }

    /**
     * @param mixed $element
     */
    public function add($element): void
    {
        $this->Elements[] = $element;
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function at(int $index): mixed
    {
        if (! isset($this->Elements[$index])) {
            throw new \InvalidArgumentException('Unknown object index.');
        }

        return $this->Elements[$index];
    }
}
