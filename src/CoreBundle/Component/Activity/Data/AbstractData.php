<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Data;

/**
 * Properties of a database row. The values are stored as they are, only series are converted to arrays.
 */
abstract class AbstractData
{
    public const string ARRAY_SEPARATOR = '|';

    /**
     * @var array<string, mixed>
     */
    protected array $Data = [];

    protected int $numberOfPoints = 0;

    protected bool $checkArraySizes = false;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data = [])
    {
        $this->readData($data);

        if ($this->checkArraySizes) {
            $this->checkArraySizes();
        } else {
            $this->count();
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    final protected function readData(array $data): void
    {
        foreach ($this->properties() as $key) {
            if (isset($data[$key]) && $data[$key] !== '') {
                $this->Data[$key] = $this->isArray($key) && ! is_array($data[$key]) ? self::explode((string) $data[$key]) : $data[$key];
            } else {
                $this->Data[$key] = $this->isArray($key) ? [] : ($this->canBeNull($key) ? null : '');
            }
        }
    }

    protected function count(): void
    {
        $this->numberOfPoints = 0;

        foreach ($this->properties() as $key) {
            if ($this->isArray($key)) {
                $num = count($this->Data[$key]);

                if ($num > $this->numberOfPoints) {
                    $this->numberOfPoints = $num;
                }
            }
        }
    }

    public function num(): int
    {
        return $this->numberOfPoints;
    }

    /**
     * @throws \RuntimeException
     */
    protected function checkArraySizes(): void
    {
        $this->numberOfPoints = 0;

        foreach ($this->properties() as $key) {
            if ($this->isArray($key)) {
                try {
                    $this->checkArraySize(count($this->Data[$key]));
                } catch (\RuntimeException $E) {
                    throw new \RuntimeException($E->getMessage() . ' (for ' . $key . ')', $E->getCode(), $E);
                }
            }
        }
    }

    /**
     * @throws \RuntimeException
     */
    protected function checkArraySize(int $num): void
    {
        if ($num === 0) {
            return;
        }

        if ($this->numberOfPoints > 0 && $num !== $this->numberOfPoints) {
            throw new \RuntimeException('Data arrays must be of the same size. (' . $num . ' != ' . $this->numberOfPoints . ')');
        }

        $this->numberOfPoints = $num;
    }

    /**
     * @return array<int, string>
     */
    abstract public function properties(): array;

    protected function canSet(string $key): bool
    {
        return true;
    }

    public function isArray(string $key): bool
    {
        return false;
    }

    protected function canBeNull(string $key): bool
    {
        return false;
    }

    /**
     * @throws \InvalidArgumentException
     * @throws \RuntimeException
     */
    public function set(string $key, mixed $value): void
    {
        if (! array_key_exists($key, $this->Data)) {
            throw new \InvalidArgumentException('Unknown data index "' . $key . '".');
        }

        if (! $this->canSet($key)) {
            throw new \InvalidArgumentException('"' . $key . '" can not be set.');
        }

        if ($this->isArray($key) && ! is_array($value) && (! $this->canBeNull($key) || $value !== null)) {
            throw new \RuntimeException('Value "' . $key . '" must be provided as array.');
        }

        $this->Data[$key] = $value;

        if ($this->isArray($key)) {
            $this->handleNewArraySize($value === null ? 0 : count($this->Data[$key]));
        }
    }

    protected function handleNewArraySize(int $num): void
    {
        if ($num !== $this->numberOfPoints) {
            if ($this->checkArraySizes) {
                $this->checkArraySizes();
            } else {
                $this->count();
            }
        }
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function get(string $key): mixed
    {
        if (! array_key_exists($key, $this->Data)) {
            throw new \InvalidArgumentException('Unknown data index "' . $key . '".');
        }

        return $this->Data[$key];
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function has(string $key): bool
    {
        if (! array_key_exists($key, $this->Data)) {
            throw new \InvalidArgumentException('Unknown data index "' . $key . '".');
        }

        return ! empty($this->Data[$key]);
    }

    public function clear(): void
    {
        foreach ($this->properties() as $key) {
            if ($this->isArray($key)) {
                $this->Data[$key] = [];
            } else {
                $this->Data[$key] = '';
            }
        }

        $this->numberOfPoints = 0;
    }

    public function isEmpty(): bool
    {
        return array_all($this->properties(), fn (string $key): bool => empty($this->Data[$key]) || $this->ignoreNonEmptyValue($key));
    }

    protected function ignoreNonEmptyValue(string $key): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function completeData(): array
    {
        return $this->Data;
    }

    /**
     * @return array<int, string>
     */
    public static function explode(string $string): array
    {
        return explode(self::ARRAY_SEPARATOR, $string);
    }
}
