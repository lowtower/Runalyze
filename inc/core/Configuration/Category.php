<?php

/**
 * This file contains class::Category
 * @package Runalyze\Configuration
 */

namespace Runalyze\Configuration;

use Closure;
use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Parameter;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Configuration category
 * @author Hannes Christiansen
 * @package Runalyze\Configuration
 */
abstract class Category
{
    /**
     * @var array<string, Handle>
     */
    private array $Handles = [];

    public function __construct(
        protected readonly TranslatorInterface $translator
    ) {
        $this->createHandles();
        $this->registerReloadFlags();
    }

    /**
     * A setting with an invalid stored option, e.g. a background image of an unknown type, keeps its default value.
     *
     * @param array<string, string> $data
     */
    public function setValues(array $data): void
    {
        foreach ($data as $key => $value) {
            if (isset($this->Handles[$key])) {
                try {
                    $this->Handles[$key]->object()
                        ->setFromString($value);
                } catch (InvalidArgumentException) {
                    continue;
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    final public function keys(): array
    {
        return array_keys($this->Handles);
    }

    /**
     * Internal key
     */
    abstract protected function key(): string;

    /**
     * Create values
     */
    abstract protected function createHandles(): void;

    protected function registerReloadFlags(): void {}

    final protected function addHandle(Handle $Handle): void
    {
        $this->Handles[$Handle->key()] = $Handle;
    }

    /**
     * Add handle
     */
    final protected function createHandle(string $key, Parameter $Parameter): void
    {
        $this->Handles[$key] = new Handle($key, $Parameter);
    }

    /**
     * Get value
     * @throws \InvalidArgumentException
     */
    final protected function get(string $key): mixed
    {
        return $this->object($key)
            ->value();
    }

    /**
     * Get value object
     * @throws \InvalidArgumentException
     */
    final protected function object(string $key): Parameter
    {
        if (isset($this->Handles[$key])) {
            return $this->Handles[$key]->object();
        }

        throw new \InvalidArgumentException('Asked for unknown value key "' . $key . '" in configuration category.');
    }

    /**
     * Get handle object
     * @throws \InvalidArgumentException
     */
    final protected function handle(string $key): \Runalyze\Configuration\Handle
    {
        if (isset($this->Handles[$key])) {
            return $this->Handles[$key];
        }

        throw new \InvalidArgumentException('Asked for unknown value key "' . $key . '" in configuration category.');
    }

    /**
     * @param array<string, bool|int|float|string|null> $values
     * @param (Closure(string, string, string): void)|null $persist
     * @param (Closure(Handle): int)|null $processChange Receives a changed handle after persistence; otherwise its reload flag is used.
     */
    final public function updateFromValidatedValues(array $values, ?Closure $persist = null, ?Closure $processChange = null): int
    {
        $flag = ReloadFlag::NONE;
        foreach ($this->Handles as $handle) {
            if (! array_key_exists($handle->key(), $values)) {
                continue;
            }

            $previous = $handle->value();
            $handle->object()->set($values[$handle->key()]);
            $flag = ReloadFlag::combine($flag, $this->persistChangedValue($handle, $previous, $persist, $processChange));
        }

        return $flag;
    }

    /**
     * @param (Closure(string, string, string): void)|null $persist
     * @param (Closure(Handle): int)|null $processChange
     */
    private function persistChangedValue(Handle $handle, mixed $previous, ?Closure $persist, ?Closure $processChange = null): int
    {
        if ($previous == $handle->value()) {
            return ReloadFlag::NONE;
        }

        if ($persist instanceof Closure) {
            $persist($this->key(), $handle->key(), $handle->object()->valueAsString());
        }

        return $processChange instanceof Closure ? $processChange($handle) : $handle->reloadFlag();
    }
}
