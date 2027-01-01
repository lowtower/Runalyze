<?php

declare(strict_types=1);

namespace App\Component\Activity\Intensity;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use JsonException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class HeartRateDistributionReader
{
    public function __construct(
        private readonly Connection $connection,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix
    ) {}

    /**
     * @param int|null $from first timestamp of the period
     * @param int|null $until first timestamp after the period
     * @return iterable<int, array<int, int>> timestamp of the activity => seconds by heart rate [bpm], keys can occur twice
     * @throws JsonException
     */
    public function find(int $accountId, int $sportId, ?int $from = null, ?int $until = null): iterable
    {
        $rows = $this->connection->iterateNumeric(
            'SELECT `t`.`time`, `hr`.`seconds` ' . $this->distributionsOfAccount() . ' AND `t`.`sportid` = ? AND `t`.`time` >= ? AND `t`.`time` < ? ORDER BY `t`.`time`, `t`.`id`',
            [$accountId, $sportId, $from ?? PHP_INT_MIN, $until ?? PHP_INT_MAX],
            [ParameterType::INTEGER, ParameterType::INTEGER, ParameterType::INTEGER, ParameterType::INTEGER]
        );

        foreach ($rows as [$time, $seconds]) {
            yield (int) $time => json_decode((string) $seconds, true, flags: JSON_THROW_ON_ERROR);
        }
    }

    /**
     * @return array<int, int> timestamps of the latest activities by sport
     */
    public function findLatestTimes(int $accountId): array
    {
        return array_map(intval(...), $this->connection->fetchAllKeyValue(
            'SELECT `t`.`sportid`, MAX(`t`.`time`) ' . $this->distributionsOfAccount() . ' GROUP BY `t`.`sportid`',
            [$accountId],
            [ParameterType::INTEGER]
        ));
    }

    /**
     * Activities from before the first calculation and from backups have no distribution.
     */
    public function hasActivitiesWithoutDistribution(int $accountId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1
            FROM `' . $this->databasePrefix . 'trackdata` AS `td`
            LEFT JOIN `' . $this->databasePrefix . 'heart_rate_distribution` AS `hr` ON `hr`.`activity_id` = `td`.`activityid`
            WHERE `td`.`accountid` = ? AND `td`.`time` IS NOT NULL AND `td`.`heartrate` IS NOT NULL AND `hr`.`activity_id` IS NULL
            LIMIT 1',
            [$accountId],
            [ParameterType::INTEGER]
        ) !== false;
    }

    /**
     * @return int|null latest lactate threshold that a device has estimated [bpm]
     */
    public function findEstimatedThreshold(int $accountId, int $sportId): ?int
    {
        $heartRate = $this->connection->fetchOne(
            'SELECT `fit_lactate_threshold_hr` FROM `' . $this->databasePrefix . 'training`
            WHERE `accountid` = ? AND `sportid` = ? AND `fit_lactate_threshold_hr` > 0
            ORDER BY `time` DESC LIMIT 1',
            [$accountId, $sportId],
            [ParameterType::INTEGER, ParameterType::INTEGER]
        );

        return $heartRate === false ? null : (int) $heartRate;
    }

    private function distributionsOfAccount(): string
    {
        return 'FROM `' . $this->databasePrefix . 'heart_rate_distribution` AS `hr`
            INNER JOIN `' . $this->databasePrefix . 'training` AS `t` ON `t`.`id` = `hr`.`activity_id` AND `t`.`accountid` = `hr`.`accountid`
            WHERE `hr`.`accountid` = ?';
    }
}
