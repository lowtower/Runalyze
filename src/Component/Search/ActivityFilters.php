<?php

declare(strict_types=1);

namespace App\Component\Search;

/**
 * Filters of the activity list as they are in its address, without unused fields of the form.
 */
final readonly class ActivityFilters
{
    private const array OTHER_PARAMETERS = ['id', 'page', 'resultsPerPage', 'send-to-multi-editor'];

    /**
     * @param array<string, mixed> $values
     */
    private function __construct(
        public array $values
    ) {}

    /**
     * @param array<array-key, mixed> $query
     */
    public static function fromQuery(array $query): self
    {
        $operators = is_array($query['opt'] ?? null) ? $query['opt'] : [];
        unset($query['opt']);

        $values = array_filter(
            $query,
            static fn (mixed $value, int|string $key): bool => is_string($key) && ! in_array($key, self::OTHER_PARAMETERS, true) && ! in_array($value, ['', null, []], true),
            ARRAY_FILTER_USE_BOTH
        );

        if (($values['search-sort-by'] ?? 'time') === 'time' && ($values['search-sort-order'] ?? 'DESC') === 'DESC') {
            unset($values['search-sort-by'], $values['search-sort-order']);
        }

        $usedOperators = array_intersect_key($operators, $values);

        return new self($usedOperators === [] ? $values : $values + [
            'opt' => $usedOperators,
        ]);
    }

    /**
     * @param list<string> $names
     */
    public function without(array $names): self
    {
        return self::fromQuery(array_diff_key($this->values, array_flip($names)));
    }

    /**
     * An open time range starts with the first activity or ends today.
     *
     * @return array<string, mixed>
     */
    public function forSearch(string $today): array
    {
        if (! isset($this->values['date-from']) && ! isset($this->values['date-to'])) {
            return $this->values;
        }

        return $this->values + [
            'date-from' => '1970-01-01',
            'date-to' => $today,
        ];
    }
}
