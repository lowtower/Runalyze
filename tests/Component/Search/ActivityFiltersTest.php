<?php

declare(strict_types=1);

namespace App\Tests\Component\Search;

use App\Component\Search\ActivityFilters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class ActivityFiltersTest extends TestCase
{
    /**
     * @param array<array-key, mixed> $query
     * @param array<string, mixed> $expected
     */
    #[DataProvider('queries')]
    public function testOnlyUsedFieldsAreFilters(array $query, array $expected): void
    {
        $filters = ActivityFilters::fromQuery($query);

        $this->assertSame($expected, $filters->values);
        $this->assertSame($expected, ActivityFilters::fromQuery($filters->values)->values);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, array<string, mixed>}>
     */
    public static function queries(): iterable
    {
        yield 'empty fields and their operators' => [
            [
                'title' => '',
                'sportid' => [],
                'distance' => '10',
                'is_race' => '0',
                'opt' => [
                    'title' => 'like',
                    'distance' => 'gt',
                ],
            ],
            [
                'distance' => '10',
                'is_race' => '0',
                'opt' => [
                    'distance' => 'gt',
                ],
            ],
        ];
        yield 'parameters of the page' => [[
            'id' => '1',
            'page' => '2',
            'send-to-multi-editor' => '1',
            'resultsPerPage' => '200',
            5 => 'x',
            'opt' => 'invalid',
        ], []];
        yield 'default order' => [[
            'search-sort-by' => 'time',
            'search-sort-order' => 'DESC',
        ], []];
        yield 'other order' => [
            [
                'search-sort-by' => 'time',
                'search-sort-order' => 'ASC',
            ],
            [
                'search-sort-by' => 'time',
                'search-sort-order' => 'ASC',
            ],
        ];
    }

    public function testFiltersCanBeRemovedWithTheirOperators(): void
    {
        $filters = ActivityFilters::fromQuery([
            'title' => 'run',
            'distance' => '10',
            'opt' => [
                'title' => 'like',
                'distance' => 'gt',
            ],
        ]);

        $this->assertSame([
            'title' => 'run',
            'opt' => [
                'title' => 'like',
            ],
        ], $filters->without(['distance'])->values);
    }

    public function testOpenTimeRangesAreCompletedForTheSearch(): void
    {
        $this->assertSame([], ActivityFilters::fromQuery([])->forSearch('2027-01-01'));
        $this->assertSame([
            'date-from' => '2026-06-01',
            'date-to' => '2027-01-01',
        ], ActivityFilters::fromQuery([
            'date-from' => '2026-06-01',
        ])->forSearch('2027-01-01'));
        $this->assertSame([
            'date-to' => '2026-06-01',
            'date-from' => '1970-01-01',
        ], ActivityFilters::fromQuery([
            'date-to' => '2026-06-01',
        ])->forSearch('2027-01-01'));
    }
}
