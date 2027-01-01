<?php

declare(strict_types=1);

namespace App\Component\Activity\BestEffort;

use App\Component\Activity\Data\RouteSeries;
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

    /**
     * @param array<int, float|int|numeric-string|null> $elevations [m]
     */
    public function update(int $activityId, int $accountId, TrackSeries $series, bool $powerIsEstimated, array $elevations = []): void
    {
        $this->remove($activityId);

        $results = $this->calculator->calculate($series, ! $powerIsEstimated, $elevations);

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
            $this->updateFromDatabase($activityIds, $accountId);
        }

        return count($missingBefore) - count($this->activityIdsWithoutBestEfforts($accountId));
    }

    public function updateForRoute(int $routeId, int $accountId): void
    {
        $this->updateFromDatabase($this->connection->fetchFirstColumn(
            'SELECT `id` FROM `' . $this->databasePrefix . 'training` WHERE `accountid` = ? AND `routeid` = ?',
            [$accountId, $routeId],
            [ParameterType::INTEGER, ParameterType::INTEGER]
        ), $accountId);
    }

    /**
     * @param list<int|string> $activityIds
     */
    private function updateFromDatabase(array $activityIds, int $accountId): void
    {
        foreach ($this->trackdata($activityIds, $accountId) as $row) {
            $this->update(
                (int) $row['activityid'],
                $accountId,
                TrackSeries::fromDatabase($row),
                (bool) $row['is_power_calculated'],
                RouteSeries::fromDatabase($row)->elevations()
            );
        }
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
            'SELECT `td`.`activityid`, `td`.`time`, `td`.`distance`, `td`.`power`, `td`.`pauses`, `t`.`is_power_calculated`, `r`.`geohashes`, `r`.`elevations_original`, `r`.`elevations_corrected`
            FROM `' . $this->databasePrefix . 'trackdata` AS `td`
            INNER JOIN `' . $this->databasePrefix . 'training` AS `t` ON `t`.`id` = `td`.`activityid` AND `t`.`accountid` = `td`.`accountid`
            LEFT JOIN `' . $this->databasePrefix . 'route` AS `r` ON `r`.`id` = `t`.`routeid` AND `r`.`accountid` = `t`.`accountid`
            WHERE `td`.`accountid` = ? AND `td`.`activityid` IN (?)
            ORDER BY `td`.`activityid`',
            [$accountId, $activityIds],
            [ParameterType::INTEGER, ArrayParameterType::INTEGER]
        );
    }
}
