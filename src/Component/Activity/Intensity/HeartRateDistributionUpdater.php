<?php

declare(strict_types=1);

namespace App\Component\Activity\Intensity;

use App\Component\Activity\Data\TrackSeries;
use App\Component\Math\Distribution;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use JsonException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stores the time at each heart rate, so that other thresholds do not need the track data again.
 */
class HeartRateDistributionUpdater
{
    /**
     * Track data of all activities of a large account do not fit into memory.
     */
    private const int BATCH_SIZE = 100;

    public function __construct(
        private readonly Connection $connection,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix
    ) {}

    /**
     * @throws JsonException
     */
    public function update(int $activityId, int $accountId, TrackSeries $series): void
    {
        $this->remove($activityId);

        if ($series->has(TrackSeries::HEARTRATE) && $series->has(TrackSeries::TIME)) {
            $this->insert($activityId, $accountId, $series);
        }
    }

    public function remove(int $activityId): void
    {
        $this->connection->delete($this->table(), [
            'activity_id' => $activityId,
        ]);
    }

    /**
     * An interrupted calculation can be started again, because finished activities are skipped.
     *
     * @return int number of activities with a new distribution
     * @throws JsonException
     */
    public function calculateMissing(int $accountId): int
    {
        $missing = $this->connection->fetchFirstColumn(
            'SELECT `td`.`activityid`
            FROM `' . $this->databasePrefix . 'trackdata` AS `td`
            LEFT JOIN `' . $this->databasePrefix . 'heart_rate_distribution` AS `hr` ON `hr`.`activity_id` = `td`.`activityid`
            WHERE `td`.`accountid` = ? AND `td`.`time` IS NOT NULL AND `td`.`heartrate` IS NOT NULL AND `hr`.`activity_id` IS NULL
            ORDER BY `td`.`activityid`',
            [$accountId],
            [ParameterType::INTEGER]
        );

        foreach (array_chunk($missing, self::BATCH_SIZE) as $activityIds) {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT `activityid`, `time`, `heartrate` FROM `' . $this->databasePrefix . 'trackdata` WHERE `accountid` = ? AND `activityid` IN (?)',
                [$accountId, $activityIds],
                [ParameterType::INTEGER, ArrayParameterType::INTEGER]
            );
            foreach ($rows as $row) {
                // Unusable track data gets an empty distribution, so that it does not stay missing.
                $this->insert((int) $row['activityid'], $accountId, TrackSeries::fromDatabase($row));
            }
        }

        return count($missing);
    }

    /**
     * @throws JsonException
     */
    private function insert(int $activityId, int $accountId, TrackSeries $series): void
    {
        $this->connection->insert($this->table(), [
            'activity_id' => $activityId,
            'seconds' => json_encode((object) $this->secondsByHeartRate($series), JSON_THROW_ON_ERROR),
            'accountid' => $accountId,
        ]);
    }

    /**
     * @return array<int, int> seconds by heart rate [bpm]
     */
    private function secondsByHeartRate(TrackSeries $series): array
    {
        if (! $series->has(TrackSeries::HEARTRATE) || ! $series->has(TrackSeries::TIME)) {
            return [];
        }

        $seconds = [];
        foreach (Distribution::fromTimeSeries($series->get(TrackSeries::HEARTRATE), $series->get(TrackSeries::TIME))->histogram() as $heartRate => $duration) {
            if ((int) $heartRate > 0 && round($duration) > 0) {
                $seconds[(int) $heartRate] = (int) round($duration);
            }
        }

        return $seconds;
    }

    private function table(): string
    {
        return $this->connection->quoteSingleIdentifier($this->databasePrefix . 'heart_rate_distribution');
    }
}
