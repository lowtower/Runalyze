<?php

declare(strict_types=1);

namespace App\Component\Activity\BestEffort;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class BestEffortReader
{
    public function __construct(
        private readonly Connection $connection,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix
    ) {}

    /**
     * Best effort for each type and length, of equal efforts the earliest one.
     *
     * @param list<BestEffortType> $types
     * @param int|null $from first timestamp of the period
     * @param int|null $until first timestamp after the period
     * @return array<string, array<int, array{value: float, activity: int, time: int}>> by type and length
     */
    public function findBest(int $accountId, int $sportId, array $types, ?int $from = null, ?int $until = null): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `type`, `length`, `value`, `activity_id`, `time` FROM (
                SELECT `be`.`type`, `be`.`length`, `be`.`value`, `be`.`activity_id`, `t`.`time`, ROW_NUMBER() OVER (
                    PARTITION BY `be`.`type`, `be`.`length`
                    ORDER BY CASE WHEN `be`.`type` IN (:distance, :adjusted) THEN `be`.`value` END, `be`.`value` DESC, `t`.`time`, `t`.`id`
                ) AS `place`
                ' . $this->effortsOfSports() . '
                AND `t`.`sportid` = :sport AND `be`.`type` IN (:types)'
                . $this->period($from, $until) . '
            ) AS `ranking`
            WHERE `place` = 1
            ORDER BY `length`',
            [
                'account' => $accountId,
                'sport' => $sportId,
                'distance' => BestEffortType::Distance->value,
                'adjusted' => BestEffortType::GradeAdjusted->value,
                'duration' => BestEffortType::Duration->value,
                'types' => array_column($types, 'value'),
                ...$this->periodParameters($from, $until),
            ],
            [
                'types' => ArrayParameterType::STRING,
            ]
        );

        $best = [];
        foreach ($rows as $row) {
            $best[$row['type']][(int) $row['length']] = [
                'value' => (float) $row['value'],
                'activity' => (int) $row['activity_id'],
                'time' => (int) $row['time'],
            ];
        }

        return $best;
    }

    /**
     * Best times of each activity on a flat course, sorted by the time of the activity.
     *
     * @param list<int> $distances [m]
     * @param int|null $from first timestamp of the period
     * @param int|null $until first timestamp after the period
     * @return list<array{length: int, value: float, time: int}>
     */
    public function findGradeAdjustedTimes(int $accountId, int $sportId, array $distances, ?int $from = null, ?int $until = null): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `be`.`length`, `be`.`value`, `t`.`time` ' . $this->effortsOfSports() . '
            AND `t`.`sportid` = :sport AND `be`.`type` = :adjusted AND `be`.`length` IN (:lengths)'
            . $this->period($from, $until) . '
            ORDER BY `t`.`time`, `t`.`id`, `be`.`length`',
            [
                'account' => $accountId,
                'sport' => $sportId,
                'distance' => BestEffortType::Distance->value,
                'adjusted' => BestEffortType::GradeAdjusted->value,
                'duration' => BestEffortType::Duration->value,
                'lengths' => $distances,
                ...$this->periodParameters($from, $until),
            ],
            [
                'lengths' => ArrayParameterType::INTEGER,
            ]
        );

        return array_map(static fn (array $row): array => [
            'length' => (int) $row['length'],
            'value' => (float) $row['value'],
            'time' => (int) $row['time'],
        ], $rows);
    }

    /**
     * @return array<int, array<string, int>> timestamps of the latest activities with best efforts by sport and type
     */
    public function findLatestTimes(int $accountId): array
    {
        $times = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `t`.`sportid`, `be`.`type`, MAX(`t`.`time`) AS `latest` ' . $this->effortsOfSports() . ' GROUP BY `t`.`sportid`, `be`.`type`',
            [
                'account' => $accountId,
                'distance' => BestEffortType::Distance->value,
                'adjusted' => BestEffortType::GradeAdjusted->value,
                'duration' => BestEffortType::Duration->value,
            ]
        ) as $row) {
            $times[(int) $row['sportid']][$row['type']] = (int) $row['latest'];
        }

        return $times;
    }

    /**
     * Activities from before the first calculation and from backups have no best efforts.
     */
    public function hasActivitiesWithoutBestEfforts(int $accountId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1
            FROM `' . $this->databasePrefix . 'trackdata` AS `td`
            INNER JOIN `' . $this->databasePrefix . 'training` AS `t` ON `t`.`id` = `td`.`activityid`
            LEFT JOIN `' . $this->databasePrefix . 'best_effort` AS `be` ON `be`.`activity_id` = `td`.`activityid`
            WHERE `td`.`accountid` = ? AND `td`.`time` IS NOT NULL AND `td`.`distance` IS NOT NULL AND `t`.`distance` >= 1 AND `be`.`activity_id` IS NULL
            LIMIT 1',
            [$accountId],
            [ParameterType::INTEGER]
        ) !== false;
    }

    private function period(?int $from, ?int $until): string
    {
        return ($from === null ? '' : ' AND `t`.`time` >= :from')
            . ($until === null ? '' : ' AND `t`.`time` < :until');
    }

    /**
     * @return array<string, int>
     */
    private function periodParameters(?int $from, ?int $until): array
    {
        return array_filter([
            'from' => $from,
            'until' => $until,
        ], static fn (?int $time): bool => $time !== null);
    }

    private function effortsOfSports(): string
    {
        return 'FROM `' . $this->databasePrefix . 'best_effort` AS `be`
            INNER JOIN `' . $this->databasePrefix . 'training` AS `t` ON `t`.`id` = `be`.`activity_id` AND `t`.`accountid` = `be`.`accountid`
            WHERE `be`.`accountid` = :account
            AND (`be`.`type` NOT IN (:distance, :adjusted) OR `be`.`value` >= ' . $this->limits(BestEffortCalculator::DISTANCES, static fn (int $distance): float => RunningWorldRecords::TIMES[$distance]) . ')
            AND (`be`.`type` <> :duration OR `be`.`value` <= ' . $this->limits(BestEffortCalculator::DURATIONS, RunningWorldRecords::distanceLimit(...)) . ')';
    }

    /**
     * @param list<int> $lengths
     * @param callable(int): float $limit
     */
    private function limits(array $lengths, callable $limit): string
    {
        return 'CASE `be`.`length` ' . implode(' ', array_map(
            static fn (int $length): string => sprintf('WHEN %d THEN %.2F', $length, $limit($length)),
            $lengths
        )) . ' END';
    }
}
