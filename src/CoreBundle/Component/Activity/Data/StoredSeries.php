<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Data;

/**
 * Prepares the pipe-separated series of a database row for the models, which expect numeric series of the same size.
 *
 * Imports, backups and older versions may have stored gaps, invalid values or series of different sizes.
 */
final class StoredSeries
{
    private const float MAX_ABSOLUTE_VALUE = 1_000_000_000.0;

    private const string GEOHASH_PATTERN = '/^[0-9b-hjkmnp-z]{1,12}$/D';

    /**
     * @param array<string, mixed> $row
     * @param list<string> $columns
     * @return array<string, mixed> invalid values are null, series without any valid value are null
     */
    public static function withNumericValues(array $row, array $columns, float $maximum = self::MAX_ABSOLUTE_VALUE): array
    {
        foreach ($columns as $column) {
            $values = array_map(
                static fn (mixed $value): int|float|null => self::number($value, $maximum),
                self::split($row[$column] ?? null)
            );
            $row[$column] = array_any($values, static fn (int|float|null $value): bool => $value !== null) ? $values : null;
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $columns columns with numeric values that never decrease, e.g. the time
     * @return array<string, mixed>
     */
    public static function withoutDecreasingValues(array $row, array $columns): array
    {
        foreach ($columns as $column) {
            $values = $row[$column] ?? null;
            if (! is_array($values)) {
                continue;
            }

            $current = 0;
            foreach ($values as $index => $value) {
                if ($value !== null && $value >= $current) {
                    $current = $value;
                }

                $values[$index] = $current;
            }

            $row[$column] = $values;
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed> the column contains only positive values, its size may change
     */
    public static function withPositiveValuesOnly(array $row, string $column): array
    {
        $row = self::withNumericValues($row, [$column]);
        $values = array_filter($row[$column] ?? [], static fn (int|float|null $value): bool => $value > 0);
        $row[$column] = $values === [] ? null : array_values($values);

        return $row;
    }

    /**
     * An invalid geohash is replaced by the previous position.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed> the column is null if there is no valid geohash
     */
    public static function withValidGeohashes(array $row, string $column): array
    {
        $geohashes = array_map(
            static fn (mixed $geohash): string => is_string($geohash) && preg_match(self::GEOHASH_PATTERN, $geohash) === 1 ? $geohash : '',
            self::split($row[$column] ?? null)
        );
        $row[$column] = array_any($geohashes, static fn (string $geohash): bool => $geohash !== '') ? $geohashes : null;

        return $row;
    }

    /**
     * Removes all series that do not have the most common size.
     *
     * A series with one value more or less is adjusted at its beginning.
     *
     * @param array<string, mixed> $row
     * @param list<string> $columns
     * @return array<string, mixed>
     */
    public static function withEqualSizes(array $row, array $columns): array
    {
        $sizes = [];
        foreach ($columns as $column) {
            if (is_array($row[$column] ?? null)) {
                $sizes[$column] = count($row[$column]);
            }
        }

        if ($sizes === []) {
            return $row;
        }

        $frequencies = array_count_values($sizes);
        arsort($frequencies);
        $commonSize = array_key_first($frequencies);

        foreach ($sizes as $column => $size) {
            $row[$column] = match ($size - $commonSize) {
                0 => $row[$column],
                1 => array_slice($row[$column], 1),
                -1 => [$row[$column][0], ...$row[$column]],
                default => null,
            };
        }

        return $row;
    }

    /**
     * @return list<mixed>
     */
    private static function split(mixed $series): array
    {
        if (is_array($series)) {
            return array_values($series);
        }

        return is_string($series) && $series !== '' ? explode(AbstractData::ARRAY_SEPARATOR, $series) : [];
    }

    private static function number(mixed $value, float $maximum): int|float|null
    {
        if (! is_numeric($value)) {
            return null;
        }

        $number = $value + 0;

        return abs($number) <= $maximum ? $number : null;
    }
}
