<?php

declare(strict_types=1);

namespace App\Component\Activity\BestEffort;

use App\Component\Activity\Data\TrackSeries;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class BestEffortUpdater
{
    /**
     * Track data of all activities of a large account do not fit into memory.
     */
    private const int BATCH_SIZE = 50;

    public function __construct(
        private readonly Connection $connection,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix,
        private readonly BestEffortCalculator $calculator = new BestEffortCalculator()
    ) {}

    public function update(int $activityId, int $accountId, TrackSeries $series, bool $powerIsEstimated): void
    {
        $this->remove($activityId);

        $results = $this->calculator->calculate($series, ! $powerIsEstimated);

        if ($results === []) {
            return;
        }

        $this->connection->executeStatement(
            'INSERT INTO `' . $this->databasePrefix . 'best_effort` (`activity_id`, `type`, `length`, `value`, `accountid`) VALUES '
                . implode(', ', array_fill(0, count($results), '(?, ?, ?, ?, ?)')),
            array_merge(...array_map(
                static fn (BestEffortResult $result): array => [$activityId, $result->type->value, $result->length, $result->value, $accountId],
                $results
            ))
        );
    }

    public function remove(int $activityId): void
    {
        $this->connection->delete($this->connection->quoteSingleIdentifier($this->databasePrefix . 'best_effort'), [
            'activity_id' => $activityId,
        ]);
    }

    /**
     * An interrupted calculation can be started again, because activities with best efforts are skipped.
     *
     * @return int number of activities with new best efforts
     */
    public function calculateMissing(int $accountId): int
    {
        $missingBefore = $this->activityIdsWithoutBestEfforts($accountId);

        foreach (array_chunk($missingBefore, self::BATCH_SIZE) as $activityIds) {
            foreach ($this->trackdata($activityIds, $accountId) as $row) {
                $this->update((int) $row['activityid'], $accountId, TrackSeries::fromDatabase($row), (bool) $row['is_power_calculated']);
            }
        }

        return count($missingBefore) - count($this->activityIdsWithoutBestEfforts($accountId));
    }

    /**
     * @return list<int|string>
     */
    private function activityIdsWithoutBestEfforts(int $accountId): array
    {
        return $this->connection->fetchFirstColumn(
            'SELECT `td`.`activityid`
            FROM `' . $this->databasePrefix . 'trackdata` AS `td`
            LEFT JOIN `' . $this->databasePrefix . 'best_effort` AS `be` ON `be`.`activity_id` = `td`.`activityid`
            WHERE `td`.`accountid` = ? AND `td`.`time` IS NOT NULL AND `be`.`activity_id` IS NULL
            ORDER BY `td`.`activityid`',
            [$accountId],
            [ParameterType::INTEGER]
        );
    }

    /**
     * @param list<int|string> $activityIds
     * @return list<array<string, mixed>>
     */
    private function trackdata(array $activityIds, int $accountId): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT `td`.`activityid`, `td`.`time`, `td`.`distance`, `td`.`power`, `td`.`pauses`, `t`.`is_power_calculated`
            FROM `' . $this->databasePrefix . 'trackdata` AS `td`
            INNER JOIN `' . $this->databasePrefix . 'training` AS `t` ON `t`.`id` = `td`.`activityid` AND `t`.`accountid` = `td`.`accountid`
            WHERE `td`.`accountid` = ? AND `td`.`activityid` IN (?)
            ORDER BY `td`.`activityid`',
            [$accountId, $activityIds],
            [ParameterType::INTEGER, ArrayParameterType::INTEGER]
        );
    }
}
