<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Sum;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final readonly class SumChartQuery
{
    public function __construct(
        private Connection $connection,
        private int $accountId,
        private string $tablePrefix,
        private bool $onlyPublic
    ) {}

    public function hasDurationOnlyActivities(int $sportId, SumChartRange $range): bool
    {
        [$where, $parameters] = $this->filter($range, $sportId);

        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->trainingTable() . ' tr WHERE ' . $where . ' AND tr.distance = 0 AND tr.s > 0',
            $parameters,
            array_fill_keys(array_keys($parameters), ParameterType::INTEGER)
        ) > 0;
    }

    /**
     * @param 'sport'|'type'|'race' $group
     * @param 'distance'|'duration'|'trimp' $metric
     * @return list<array{sportid: int, typeid: int|null, wk: int, sum: float, timer: int}>
     */
    public function fetchTotals(SumChartRange $range, ?int $sportId, string $group, string $metric): array
    {
        [$where, $parameters] = $this->filter($range, $sportId);
        $cases = [];

        foreach (array_slice($range->ends(), 0, -1) as $index => $end) {
            $key = 'period_end_' . $index;
            $cases[] = 'WHEN tr.time < :' . $key . ' THEN ' . $index;
            $parameters[$key] = $end;
        }

        $timer = $cases === [] ? '0' : '(CASE ' . implode(' ', $cases) . ' ELSE ' . ($range->count() - 1) . ' END)';
        $sum = match ($metric) {
            'distance' => 'SUM(tr.distance)',
            'duration' => 'SUM(tr.s) / 3600.0',
            'trimp' => 'SUM(tr.trimp)',
        };
        $race = '(r.official_time IS NOT NULL)';
        $groupBy = match ($group) {
            'sport' => 'tr.sportid',
            'type' => 'tr.typeid',
            'race' => 'wk',
        };
        $columns = match ($group) {
            'sport' => 'tr.sportid AS sportid, NULL AS typeid, 0 AS wk',
            'type' => '0 AS sportid, tr.typeid AS typeid, 0 AS wk',
            'race' => '0 AS sportid, NULL AS typeid, ' . $race . ' AS wk',
        };
        $join = $group === 'race' ? ' LEFT JOIN `' . $this->tablePrefix . 'raceresult` r ON tr.id = r.activity_id AND tr.accountid = r.accountid' : '';

        $rows = $this->connection->fetchAllAssociative(
            'SELECT ' . $columns . ', COALESCE(' . $sum . ', 0) AS sum, ' . $timer . ' AS timer FROM ' . $this->trainingTable() . ' tr'
                . $join . ' WHERE ' . $where . ' GROUP BY ' . $groupBy . ', timer',
            $parameters,
            array_fill_keys(array_keys($parameters), ParameterType::INTEGER)
        );

        return array_map(static fn (array $row): array => [
            'sportid' => (int) $row['sportid'],
            'typeid' => $row['typeid'] === null ? null : (int) $row['typeid'],
            'wk' => (int) $row['wk'],
            'sum' => (float) $row['sum'],
            'timer' => (int) $row['timer'],
        ], $rows);
    }

    /**
     * @return array{string, array<string, int>}
     */
    private function filter(SumChartRange $range, ?int $sportId): array
    {
        $where = 'tr.accountid = :account AND tr.time >= :start AND tr.time < :end';
        $parameters = [
            'account' => $this->accountId,
            'start' => $range->start(),
            'end' => $range->end(),
        ];

        if ($sportId !== null) {
            $where .= ' AND tr.sportid = :sport';
            $parameters['sport'] = $sportId;
        }

        if ($this->onlyPublic) {
            $where .= ' AND tr.is_public = 1';
        }

        return [$where, $parameters];
    }

    private function trainingTable(): string
    {
        return '`' . $this->tablePrefix . 'training`';
    }
}
