<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Backup;

use InvalidArgumentException;
use JsonException;

final class JsonBackupRow
{
    private const int NESTING_DEPTH = 3;

    /**
     * @return array{int|string, array<string, mixed>}
     * @throws JsonException
     * @throws InvalidArgumentException
     */
    public static function decode(string $line): array
    {
        $decoded = json_decode($line, true, self::NESTING_DEPTH, flags: JSON_THROW_ON_ERROR);
        if (! is_array($decoded) || count($decoded) !== 1) {
            throw new InvalidArgumentException('Invalid backup data row.');
        }

        $id = key($decoded);
        $values = current($decoded);
        if ((! is_int($id) && $id !== '') || ! is_array($values) || $values === []) {
            throw new InvalidArgumentException('Invalid backup data row.');
        }

        foreach ($values as $column => $value) {
            if (! is_string($column) || (! is_scalar($value) && $value !== null)) {
                throw new InvalidArgumentException('Invalid backup data row.');
            }
        }

        return [$id, $values];
    }
}
