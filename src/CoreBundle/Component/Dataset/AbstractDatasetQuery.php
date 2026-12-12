<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use InvalidArgumentException;
use Runalyze\Dataset\Keys;
use Runalyze\Dataset\Keys\Pace;
use Runalyze\Dataset\SummaryMode;
use Runalyze\Util\LocalTime;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractDatasetQuery extends DatasetProjection
{
    public const int YEAR_TIMERANGE = 31622400;

    public const int MONTH_TIMERANGE = 2678400;

    private bool $showOnlyPublicActivities = false;

    public function __construct(
        DatasetConfiguration $configuration,
        protected readonly int $accountId,
        TranslatorInterface $translator,
        protected readonly string $databasePrefix
    ) {
        parent::__construct($configuration, $translator, $databasePrefix);
    }

    public function getConfiguration(): DatasetConfiguration
    {
        return $this->Configuration;
    }

    public function showOnlyPublicActivities(bool $flag = true): void
    {
        $this->showOnlyPublicActivities = $flag;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchActivities(int $timeStart, int $timeEnd, ?int $sportId = null, bool $allKeys = false): array
    {
        return $this->fetchRows(...$this->activityQuery($timeStart, $timeEnd, $sportId, $allKeys));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchActivitySports(int $timeStart, int $timeEnd, ?int $sportIdSelected): array
    {
        return $this->fetchRows(...$this->activitySportsQuery($timeStart, $timeEnd, $sportIdSelected));
    }

    /**
     * @return array{string, array<string, int>}
     */
    protected function activityQuery(int $timeStart, int $timeEnd, ?int $sportId, bool $allKeys): array
    {
        $this->resetJoins();
        $columns = $allKeys ? $this->queryToSelectAllKeys() : $this->queryToSelectActiveKeys();
        [$where, $parameters] = $this->activityFilter($timeStart, $timeEnd, $sportId);

        return [
            'SELECT `t`.`id`, `t`.`time`, `t`.`s` AS `' . Pace::DURATION_SUM_WITH_DISTANCE_KEY . '`,
                DATE(FROM_UNIXTIME(`t`.`time`)) AS `date`,
                IF(r.activity_id IS NULL, 0, 1) AS `is_race`, '
                . $columns . $this->queryToSelectJoinedFields()
                . ' FROM `' . $this->databasePrefix . 'training` AS `t`
                LEFT JOIN `' . $this->databasePrefix . 'raceresult` AS `r` ON `t`.`id` = `r`.`activity_id` '
                . $this->queryToJoinTables() . ' WHERE ' . $where . ' '
                . $this->queryToGroupByActivity() . ' ORDER BY `time` ASC',
            $parameters,
        ];
    }

    /**
     * @return array{string, array<string, int>}
     */
    protected function activitySportsQuery(int $timeStart, int $timeEnd, ?int $sportIdSelected): array
    {
        [$where, $parameters] = $this->activityFilter($timeStart, $timeEnd, null);
        $sql = 'SELECT id, name, img FROM
            (SELECT s.id, s.name, s.img, COUNT(*) AS c
            FROM `' . $this->databasePrefix . 'sport` AS s
            JOIN `' . $this->databasePrefix . 'training` AS t ON s.id = t.sportid AND s.accountid = t.accountid
            WHERE ' . $where . '
            GROUP BY s.id, s.name, s.img ORDER BY c DESC LIMIT 7) AS sub';

        if ($sportIdSelected !== null) {
            $sql .= ' UNION SELECT s.id, s.name, s.img FROM `' . $this->databasePrefix . 'sport` AS s WHERE s.id = :selectedSport AND s.accountid = :selectedAccount';
            $parameters['selectedSport'] = $sportIdSelected;
            $parameters['selectedAccount'] = $this->accountId;
        }

        return [$sql . ' ORDER BY id ASC', $parameters];
    }

    /**
     * @return array<string, mixed>|false
     */
    public function fetchSummaryForSport(int $sportid, int $timeStart = 0, int|false $timeEnd = false): array|false
    {
        return $this->fetchSummaryForAllSport($timeStart, $timeEnd, $sportid)[0] ?? false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchSummaryForAllSport(int $timeStart = 0, int|false $timeEnd = false, ?int $sportId = null): array
    {
        [$where, $parameters] = $this->activityFilter($timeStart, $timeEnd, $sportId);

        return $this->fetchRows(
            'SELECT `time`, `sportid`, ' . $this->summaryColumns()
            . ' FROM `' . $this->databasePrefix . 'training` AS `t` WHERE ' . $where . ' GROUP BY `sportid`',
            $parameters
        );
    }

    /**
     * @return list<array<string, mixed>>
     * @throws InvalidArgumentException if the period is not positive
     */
    public function fetchSummaryForTimerange(int $sportid, int $timerange = 604800, int $timeStart = 0, int|false $timeEnd = false): array
    {
        if ($timerange <= 0) {
            throw new InvalidArgumentException('Dataset summary period must be positive.');
        }

        $timeEnd = $timeEnd ?: LocalTime::now();
        [$where, $parameters] = $this->activityFilter($timeStart, $timeEnd, $sportid > 0 ? $sportid : null);

        if ($timerange === self::YEAR_TIMERANGE) {
            $bucket = (int) LocalTime::date('Y', $timeEnd) . ' - YEAR(FROM_UNIXTIME(`t`.`time`))';
        } elseif ($timerange === self::MONTH_TIMERANGE) {
            $bucket = (int) LocalTime::date('m', $timeEnd) . ' - MONTH(FROM_UNIXTIME(`t`.`time`)) + 12*('
                . (int) LocalTime::date('Y', $timeEnd) . ' - YEAR(FROM_UNIXTIME(`t`.`time`)))';
        } else {
            $bucket = 'FLOOR((:bucketEnd - `t`.`time`) / :period)';
            $parameters['bucketEnd'] = $timeEnd;
            $parameters['period'] = $timerange;
        }

        return $this->fetchRows(
            'SELECT ' . ($sportid > 0 ? '`sportid`' : '0') . ', ' . $this->summaryColumns() . ', '
            . $bucket . ' AS `timerange` FROM `' . $this->databasePrefix . 'training` AS `t` WHERE ' . $where
            . ' GROUP BY `timerange`' . ($sportid > 0 ? ', `sportid`' : '') . ' ORDER BY `timerange` ASC',
            $parameters
        );
    }

    /**
     * @return list<int>
     */
    public function fetchShortSportIds(): array
    {
        return $this->fetchShortIds('sport', true);
    }

    /**
     * @return list<int>
     */
    public function fetchShortTypeIds(bool $short): array
    {
        return $this->fetchShortIds('type', $short);
    }

    /**
     * @param 'sport'|'type' $table
     * @return list<int>
     */
    private function fetchShortIds(string $table, bool $short): array
    {
        $rows = $this->fetchRows(
            'SELECT `id` FROM `' . $this->databasePrefix . $table . '` WHERE `short` = :short AND `accountid` = :accountId',
            [
                'short' => (int) $short,
                'accountId' => $this->accountId,
            ]
        );

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    private function summaryColumns(): string
    {
        $columns = [];
        foreach ($this->Configuration->activeKeys() as $keyId) {
            $key = Keys::get($keyId, $this->translator);
            if (! $key->isInDatabase() || ! $key->isShownInSummary()) {
                continue;
            }

            $mode = $key->summaryMode();
            $elevationCorrection = $mode === SummaryMode::VO2MAX && $this->usesElevationCorrection();
            $fields = $mode === SummaryMode::VO2MAX
                ? [$elevationCorrection ? 'vo2max_with_elevation' : 'vo2max']
                : (array) $key->column();

            foreach ($fields as $field) {
                $columns[$field] = SummaryMode::query($mode, $field, $elevationCorrection, $this->translator);
            }
        }

        return 'SUM(IF(`distance` > 0, `s`, 0)) AS `' . Pace::DURATION_SUM_WITH_DISTANCE_KEY . '`, SUM(1) AS `num`, '
            . ($columns === [] ? '1' : implode(', ', $columns));
    }

    /**
     * @return array{string, array<string, int>}
     */
    private function activityFilter(int $timeStart, int|false $timeEnd, ?int $sportId): array
    {
        // Preserve the historical browser boundary offset for local timestamps.
        $where = '`t`.`accountid` = :accountId AND `t`.`time` BETWEEN :timeStart AND :timeEnd';
        $parameters = [
            'accountId' => $this->accountId,
            'timeStart' => $timeStart - 10,
            'timeEnd' => ($timeEnd ?: LocalTime::now()) - 10,
        ];
        if ($sportId !== null) {
            $where .= ' AND `t`.`sportid` = :sportId';
            $parameters['sportId'] = $sportId;
        }

        if ($this->showOnlyPublicActivities) {
            $where .= ' AND `t`.`is_public` = 1';
        }

        return [$where, $parameters];
    }

    abstract protected function usesElevationCorrection(): bool;

    /**
     * @param array<string, int> $parameters
     * @return list<array<string, mixed>>
     */
    abstract protected function fetchRows(string $sql, array $parameters): array;
}
