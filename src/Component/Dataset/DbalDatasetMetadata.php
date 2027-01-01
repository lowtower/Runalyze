<?php

declare(strict_types=1);

namespace App\Component\Dataset;

use App\Bridge\Activity\Calculation\PaceCalculator;
use App\Component\Activity\ActivityTypeDetails;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\EquipmentDetails;
use App\Component\Activity\TagDetails;
use App\Component\Activity\Tool\PaceZones;
use App\Component\Configuration\Parameter\DatabaseOrder;
use App\Component\Math\Distribution;
use App\Component\Sport\SportDetails;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use InvalidArgumentException;

final class DbalDatasetMetadata implements DatasetMetadataProvider
{
    /**
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $rows = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly int $accountId,
        private readonly string $tablePrefix
    ) {}

    public function sport(int $sportid): SportDetails
    {
        return SportDetails::fromRow($this->row('sport', $sportid));
    }

    public function type(int $typeid): ActivityTypeDetails
    {
        return ActivityTypeDetails::fromRow($this->row('type', $typeid));
    }

    public function equipment(int $equipmentid): EquipmentDetails
    {
        return EquipmentDetails::fromRow($this->row('equipment', $equipmentid));
    }

    public function tag(int $tagid): TagDetails
    {
        return TagDetails::fromRow($this->row('tag', $tagid));
    }

    public function heartRateHistogram(int $activityId): array
    {
        $row = $this->trackData($activityId, TrackSeries::HEARTRATE);
        if ($row === []) {
            return [];
        }

        try {
            $histogram = Distribution::fromTimeSeries(
                array_map(static fn (string $bpm): ?int => (int) $bpm > 0 ? (int) $bpm : null, TrackSeries::explode($row['heartrate'])),
                array_map(intval(...), TrackSeries::explode($row['time']))
            )->histogram();
        } catch (InvalidArgumentException) {
            return [];
        }

        return array_filter($histogram, is_int(...), ARRAY_FILTER_USE_KEY);
    }

    public function paceHistogram(int $activityId): array
    {
        $trackData = TrackSeries::fromDatabase($this->trackData($activityId, TrackSeries::DISTANCE));
        $paces = PaceCalculator::calculateSeriesInSections($trackData, PaceZones::SECTION_SIZE);
        if ($paces === []) {
            return [];
        }

        return array_filter(Distribution::fromTimeSeries($paces, $trackData->time())->histogram(), is_int(...), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param TrackSeries::HEARTRATE|TrackSeries::DISTANCE $series
     * @return array<string, string> empty if the time or the series is missing
     */
    private function trackData(int $activityId, string $series): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT `time`, `' . $series . '` FROM `' . $this->tablePrefix . 'trackdata` WHERE `activityid` = ? AND `accountid` = ?',
            [$activityId, $this->accountId],
            [ParameterType::INTEGER, ParameterType::INTEGER]
        );
        if ($row === false) {
            return [];
        }

        $row = array_map(strval(...), $row);

        return in_array('', $row, true) ? [] : $row;
    }

    /**
     * @return list<SportDetails>
     */
    public function allSports(DatabaseOrder $order): array
    {
        $rows = $this->rowsFor('sport');
        $order->sort($rows);

        return array_values(array_map(SportDetails::fromRow(...), $rows));
    }

    /**
     * @return list<ActivityTypeDetails>
     */
    public function typeForSport(int $sportId, DatabaseOrder $order): array
    {
        $rows = array_filter($this->rowsFor('type'), static fn (array $row): bool => (int) $row['sportid'] === $sportId);
        $order->sort($rows);

        return array_values(array_map(ActivityTypeDetails::fromRow(...), $rows));
    }

    /**
     * @param 'sport'|'type'|'equipment'|'tag' $table
     * @return array<string, mixed>
     */
    private function row(string $table, int $id): array
    {
        return $this->rowsFor($table)[$id] ?? [];
    }

    /**
     * @param 'sport'|'type'|'equipment'|'tag' $table
     * @return array<int, array<string, mixed>>
     */
    private function rowsFor(string $table): array
    {
        if (! isset($this->rows[$table])) {
            $this->rows[$table] = [];

            foreach ($this->connection->fetchAllAssociative(
                'SELECT * FROM `' . $this->tablePrefix . $table . '` WHERE `accountid` = ?',
                [$this->accountId],
                [ParameterType::INTEGER]
            ) as $row) {
                $this->rows[$table][(int) $row['id']] = $row;
            }
        }

        return $this->rows[$table];
    }
}
