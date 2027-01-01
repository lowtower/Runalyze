<?php

namespace App\Repository;

use App\Component\Activity\ActivitySummary;
use App\Component\Configuration\Category\BasicEndurance;
use App\Component\Configuration\Category\VO2max;
use App\Component\Date\LocalTime;
use App\Component\Running\MarathonShape;
use App\Component\Unit\PaceUnit;
use App\Entity\Account;
use App\Entity\Hrv;
use App\Entity\Raceresult;
use App\Entity\Route;
use App\Entity\Sport;
use App\Entity\Swimdata;
use App\Entity\Trackdata;
use App\Entity\Training;
use App\Entity\Type;
use App\Model\Account\AccountStatistics;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;

/**
 * @extends ServiceEntityRepository<Training>
 * @phpstan-type TrainingTimeSample array{id: int, time: int, sportId: int, duration: float, distance: float, isTrack: bool, shortSport: bool, sportIcon: string}
 * @phpstan-type TopResult array{time: int, distance: float, s: float, vo2max_by_time?: float|null}
 */
class TrainingRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly ClockInterface $clock = new NativeClock()
    ) {
        parent::__construct($registry, Training::class);
    }

    /**
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function getAmountOfLoggedKilometers(bool $cache = true): bool|float|int|string|null
    {
        $query = $this->createQueryBuilder('t')
            ->select('SUM(t.distance)')
            ->getQuery();

        if ($cache) {
            $query->enableResultCache(120);
        } else {
            $query->disableResultCache();
        }

        return $query->getSingleScalarResult();
    }

    /**
     * Aggregate running activity counts and distances for one account since a
     * timestamp in the storage's timezone-neutral format.
     *
     * @return array{activity_count: int, distance_sum: float}
     */
    public function findTrainingTotalsSince(Account $account, int $sportId, int $fromTimestamp): array
    {
        $totals = $this->createQueryBuilder('t')
            ->select('COUNT(t.id) AS activity_count, SUM(t.distance) AS distance_sum')
            ->where('t.account = :account')
            ->andWhere('t.sport = :sport')
            ->andWhere('t.time >= :fromTimestamp')
            ->setParameter('account', $account)
            ->setParameter('sport', $sportId)
            ->setParameter('fromTimestamp', $fromTimestamp)
            ->getQuery()
            ->getSingleResult();

        return [
            'activity_count' => (int) $totals['activity_count'],
            'distance_sum' => (float) ($totals['distance_sum'] ?? 0.0),
        ];
    }

    /**
     * Return one partner string per activity, including solo activities in the same result.
     * The optional timestamp bounds are in the storage's timezone-neutral format.
     *
     * @return iterable<string>
     */
    public function findTrainingPartnersFor(Account $account, ?int $sport, ?int $from, ?int $until): iterable
    {
        $query = $this->activityPeriodQuery($account, $from, $until)
            ->select('CASE WHEN t.partner <> :empty THEN t.partner ELSE :empty END AS partner')
            ->setParameter('empty', '');

        if ($sport !== null) {
            $query->andWhere('t.sport = :sport')->setParameter('sport', $sport);
        }

        foreach ($query->getQuery()->toIterable() as $row) {
            yield (string) $row['partner'];
        }
    }

    /**
     * @return list<array{name: string, count: int, distance: float}>
     */
    public function findFrequentRoutesFor(Account $account, ?int $sport, ?int $from, ?int $until): array
    {
        $rows = $this->routeStatisticsQuery($account, $sport, $from, $until)
            ->select('r.name AS name, COUNT(t.id) AS routeCount, SUM(t.distance) AS distance')
            ->andWhere('r.name <> :empty')
            ->setParameter('empty', '')
            ->groupBy('r.name')
            ->orderBy('routeCount', \SortDirection::Descending)
            ->addOrderBy('r.name', \SortDirection::Ascending)
            ->setMaxResults(10)
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(static fn (array $row): array => [
            'name' => (string) $row['name'],
            'count' => (int) $row['routeCount'],
            'distance' => (float) ($row['distance'] ?? 0),
        ], $rows));
    }

    /**
     * @return iterable<string>
     */
    public function iterateVisitedRouteCitiesFor(Account $account, ?int $sport, ?int $from, ?int $until): iterable
    {
        // With no filters, each stored route contributes once, including routes without an activity.
        $query = $sport === null && $from === null && $until === null
            ? $this->getEntityManager()->createQueryBuilder()
                ->from(Route::class, 'r')
                ->where('r.account = :account')
                ->setParameter('account', $account)
            : $this->routeStatisticsQuery($account, $sport, $from, $until);

        foreach ($query->select('r.cities AS cities')->andWhere('r.cities <> :empty')->setParameter('empty', '')->getQuery()->toIterable() as $row) {
            yield (string) $row['cities'];
        }
    }

    /**
     * @return iterable<array{id: int, name: string, time: int, distance: float, sportIcon: string, geohashes: list<string>|null}>
     */
    public function iterateRecentMappedRoutesFor(Account $account, ?int $sport, ?int $from, ?int $until, int $limit): iterable
    {
        $rows = $this->routeStatisticsQuery($account, $sport, $from, $until)
            ->select('t.id AS id, r.name AS name, t.time AS time, t.distance AS distance, s.img AS sportIcon, r.geohashes AS geohashes')
            ->innerJoin('t.sport', 's', 'WITH', 's.account = :account')
            ->andWhere('r.geohashes IS NOT NULL AND r.geohashes <> :empty')
            ->setParameter('empty', '')
            ->orderBy('t.time', \SortDirection::Descending)
            ->addOrderBy('t.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->toIterable();

        foreach ($rows as $row) {
            yield [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'time' => (int) $row['time'],
                'distance' => (float) ($row['distance'] ?? 0),
                'sportIcon' => (string) $row['sportIcon'],
                'geohashes' => $row['geohashes'],
            ];
        }
    }

    /**
     * @return iterable<int, list<int>> timestamp of the activity => visited tiles, oldest first, keys can occur twice
     */
    public function iterateVisitedTilesFor(Account $account, ?int $sport, ?int $until): iterable
    {
        $rows = $this->routeStatisticsQuery($account, $sport, null, $until)
            ->select('t.time AS time, r.tiles AS tiles')
            ->andWhere('r.tiles IS NOT NULL')
            ->orderBy('t.time')
            ->getQuery()
            ->toIterable();

        foreach ($rows as $row) {
            yield (int) $row['time'] => $row['tiles'];
        }
    }

    private function routeStatisticsQuery(Account $account, ?int $sport, ?int $from, ?int $until): QueryBuilder
    {
        $query = $this->activityPeriodQuery($account, $from, $until)
            ->innerJoin('t.route', 'r', 'WITH', 'r.account = :account');

        if ($sport !== null) {
            $query->andWhere('t.sport = :sport')->setParameter('sport', $sport);
        }

        return $query;
    }

    /**
     * @return iterable<TrainingTimeSample>
     */
    public function findTrainingTimesFor(Account $account, ?int $sport, ?int $from, ?int $until): iterable
    {
        $query = $this->activityPeriodQuery($account, $from, $until)
            ->select(
                't.id AS id, t.time AS time, t.s AS duration, t.distance AS distance, t.isTrack AS isTrack',
                's.id AS sportId, s.short AS shortSport, s.img AS sportIcon'
            )
            ->innerJoin('t.sport', 's', 'WITH', 's.account = :account');

        if ($sport !== null) {
            $query->andWhere('t.sport = :sport')->setParameter('sport', $sport);
        }

        foreach ($query->getQuery()->toIterable() as $row) {
            yield [
                'id' => (int) $row['id'],
                'time' => (int) $row['time'],
                'sportId' => (int) $row['sportId'],
                'duration' => (float) ($row['duration'] ?? 0),
                'distance' => (float) ($row['distance'] ?? 0),
                'isTrack' => (bool) $row['isTrack'],
                'shortSport' => (bool) $row['shortSport'],
                'sportIcon' => (string) $row['sportIcon'],
            ];
        }
    }

    /**
     * @return array<int, array<int, int>> Activity elevation in meters, indexed by year and month
     */
    public function findMonthlyElevationFor(Account $account, ?int $sport): array
    {
        $rows = $this->elevationQuery($account, $sport)
            ->select('YEAR(FROM_UNIXTIME(t.time)) AS year, MONTH(FROM_UNIXTIME(t.time)) AS month, SUM(t.elevation) AS elevation')
            ->groupBy('year')
            ->addGroupBy('month')
            ->orderBy('year', \SortDirection::Ascending)
            ->addOrderBy('month', \SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();

        $totals = [];
        foreach ($rows as $row) {
            $totals[(int) $row['year']][(int) $row['month']] = (int) $row['elevation'];
        }

        return $totals;
    }

    /**
     * Return the ten highest activities for each ranking. The legacy rankings use route
     * elevation/distance and activity climb score, while activity elevation controls eligibility.
     *
     * @return array{elevation: list<array<string, mixed>>, grade: list<array<string, mixed>>, cs: list<array<string, mixed>>}
     */
    public function findElevationRankingsFor(Account $account, ?int $sport, ?int $from, ?int $until): array
    {
        $query = $this->elevationQuery($account, $sport, $from, $until)
            ->select(
                't.id AS id, t.time AS time, t.title AS title, t.s AS duration, t.climbScore AS climbScore',
                's.name AS sportName, s.img AS sportIcon',
                'r.name AS route, r.elevation AS elevation, r.distance AS distance',
                'r.elevation * 0.1 / NULLIF(r.distance, 0) AS grade'
            )
            ->leftJoin('t.route', 'r', 'WITH', 'r.account = :account')
            ->leftJoin('t.sport', 's', 'WITH', 's.account = :account')
            ->setMaxResults(10);

        $rankings = [];
        foreach ([
            'elevation' => 'r.elevation',
            'grade' => 'grade',
            'cs' => 't.climbScore',
        ] as $key => $order) {
            $rankings[$key] = array_values((clone $query)
                ->orderBy($order, \SortDirection::Descending)
                ->addOrderBy('t.id', \SortDirection::Ascending)
                ->getQuery()
                ->getArrayResult());
        }

        return $rankings;
    }

    private function elevationQuery(Account $account, ?int $sport, ?int $from = null, ?int $until = null): QueryBuilder
    {
        $query = $this->activityPeriodQuery($account, $from, $until)
            ->andWhere('t.elevation > 0');

        if ($sport !== null) {
            $query->andWhere('t.sport = :sport')->setParameter('sport', $sport);
        }

        return $query;
    }

    /**
     * @return array{fastest: list<array{id: int, time: int, duration: ?float, distance: ?float}>, longest: list<array{id: int, time: int, duration: ?float, distance: ?float}>}
     */
    public function findActivityRecordsFor(Account $account, int $sportId, ?int $from, ?int $until): array
    {
        $query = $this->activityPeriodQuery($account, $from, $until)
            ->select('t.id AS id, t.time AS time, t.s AS duration, t.distance AS distance')
            ->andWhere('t.sport = :sport')
            ->setParameter('sport', $sportId)
            ->setMaxResults(10);

        return [
            'fastest' => array_values((clone $query)
                ->addSelect('t.distance * 1.0 / NULLIF(t.s, 0) AS HIDDEN speed')
                ->andWhere('t.distance > 0')
                ->orderBy('speed', \SortDirection::Descending)
                ->addOrderBy('t.s', \SortDirection::Descending)
                ->addOrderBy('t.id', \SortDirection::Ascending)
                ->getQuery()
                ->getArrayResult()),
            'longest' => array_values($query
                ->orderBy('t.distance', \SortDirection::Descending)
                ->addOrderBy('t.s', \SortDirection::Descending)
                ->addOrderBy('t.id', \SortDirection::Ascending)
                ->getQuery()
                ->getArrayResult()),
        ];
    }

    /**
     * @return array<string, list<array{time: int, distance: int|float|string}>>
     */
    public function findDistanceRecordsFor(Account $account, int $sportId, ?int $from, ?int $until, bool $mondayStart): array
    {
        $query = $this->activityPeriodQuery($account, $from, $until)
            ->select('COALESCE(SUM(t.distance), 0) AS distance', 'MIN(t.time) AS time')
            ->andWhere('t.sport = :sport')
            ->setParameter('sport', $sportId)
            ->orderBy('distance', \SortDirection::Descending)
            ->addOrderBy('time', \SortDirection::Ascending)
            ->setMaxResults(10);

        $records = [];
        if ($from === null && $until === null) {
            $records['year'] = array_values((clone $query)
                ->addSelect('YEAR(FROM_UNIXTIME(t.time)) AS HIDDEN calendarYear')
                ->groupBy('calendarYear')
                ->getQuery()
                ->getArrayResult());
        }

        $records['month'] = array_values((clone $query)
            ->addSelect('YEAR(FROM_UNIXTIME(t.time)) AS HIDDEN calendarYear', 'MONTH(FROM_UNIXTIME(t.time)) AS HIDDEN calendarMonth')
            ->groupBy('calendarYear')
            ->addGroupBy('calendarMonth')
            ->getQuery()
            ->getArrayResult());

        // Unix time starts on a Thursday. Subtract the elapsed part of each
        // Monday- or Sunday-based week in the timezone-neutral activity calendar.
        $records['week'] = array_values($query
            ->addSelect('t.time - (MOD((MOD((t.time + :offset), 604800) + 604800), 604800)) AS HIDDEN weekStart')
            ->setParameter('offset', ($mondayStart ? 3 : 4) * 86400)
            ->groupBy('weekStart')
            ->getQuery()
            ->getArrayResult());

        return $records;
    }

    /**
     * @return iterable<array{time: int, duration: ?float, distance: ?float, heartRate: ?int, typeId: ?int}>
     */
    public function iterateActivityAnalysisSamples(Account $account, int $sportId, ?int $from, ?int $until): iterable
    {
        return $this->activityPeriodQuery($account, $from, $until)
            ->select('t.time AS time, t.s AS duration, t.distance AS distance, t.pulseAvg AS heartRate, IDENTITY(t.type) AS typeId')
            ->andWhere('t.sport = :sport')
            ->setParameter('sport', $sportId)
            ->getQuery()
            ->toIterable();
    }

    /**
     * @return array{slowest: int, fastest: int}|null
     */
    public function findActivityAnalysisPaceLimits(Account $account, int $sportId, ?int $from, ?int $until): ?array
    {
        $limits = $this->activityPeriodQuery($account, $from, $until)
            ->select('MAX(t.s / t.distance) AS slowest, MIN(t.s / t.distance) AS fastest')
            ->andWhere('t.sport = :sport AND t.distance > 0 AND t.s > 0')
            ->setParameter('sport', $sportId)
            ->getQuery()
            ->getSingleResult();

        if ($limits['slowest'] === null) {
            return null;
        }

        return [
            'slowest' => (int) round((float) $limits['slowest']),
            'fastest' => (int) round((float) $limits['fastest']),
        ];
    }

    /**
     * @return array<string, list<array{id: int, time: int, value: int}>>
     */
    public function findWeatherExtremesFor(Account $account, ?int $sport, ?int $from, ?int $until): array
    {
        $query = $this->weatherPeriodQuery($account, $sport, $from, $until)->setMaxResults(5);
        $result = [];
        foreach ([
            'hot' => ['temperature', \SortDirection::Descending],
            'cold' => ['temperature', \SortDirection::Ascending],
            'wind' => ['windSpeed', \SortDirection::Descending],
            'humidity' => ['humidity', \SortDirection::Descending],
        ] as $name => [$property, $direction]) {
            $result[$name] = array_values((clone $query)
                ->select('t.id AS id, t.time AS time', 't.' . $property . ' AS value')
                ->andWhere('t.' . $property . ' IS NOT NULL')
                ->orderBy('t.' . $property, $direction)
                ->addOrderBy('t.time', \SortDirection::Descending)
                ->addOrderBy('t.id', \SortDirection::Descending)
                ->getQuery()
                ->getArrayResult());
        }

        return $result;
    }

    /**
     * @return list<array{month: int|string, condition: int, count: int|string, samples: int|string, temperatureSum: int|float|string|null}>
     */
    public function findMonthlyWeatherFor(Account $account, ?int $sport, ?int $from, ?int $until): array
    {
        return array_values($this->weatherPeriodQuery($account, $sport, $from, $until)
            ->select(
                'MONTH(FROM_UNIXTIME(t.time)) AS month, t.weatherid AS condition',
                'COUNT(t.id) AS count, COUNT(t.temperature) AS samples, SUM(t.temperature) AS temperatureSum'
            )
            ->groupBy('month, t.weatherid')
            ->getQuery()
            ->getArrayResult());
    }

    /**
     * @return list<array{id: int, name: string, month: int|string, count: int|string, samples: int|string, temperatureSum: int|float|string|null, minimum: ?int, maximum: ?int}>
     */
    public function findMonthlyEquipmentWeatherFor(Account $account, int $equipmentType, ?int $sport, ?int $from, ?int $until): array
    {
        return array_values($this->weatherPeriodQuery($account, $sport, $from, $until)
            ->innerJoin('t.equipment', 'e', 'WITH', 'e.account = :account AND e.type = :equipmentType')
            ->setParameter('equipmentType', $equipmentType)
            ->select(
                'e.id AS id, e.name AS name, MONTH(FROM_UNIXTIME(t.time)) AS month',
                'COUNT(t.id) AS count, COUNT(t.temperature) AS samples, SUM(t.temperature) AS temperatureSum',
                'MIN(t.temperature) AS minimum, MAX(t.temperature) AS maximum'
            )
            ->groupBy('e.id, e.name, month')
            ->orderBy('e.id', \SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult());
    }

    /**
     * @return list<array{year: int|string, month: int|string, temperature: float|int|string}>
     */
    public function findAverageTemperaturesByMonthFor(Account $account): array
    {
        return array_values($this->activityPeriodQuery($account, null, null)
            ->select('YEAR(FROM_UNIXTIME(t.time)) AS year, MONTH(FROM_UNIXTIME(t.time)) AS month, AVG(t.temperature) AS temperature')
            ->andWhere('t.temperature IS NOT NULL')
            ->groupBy('year, month')
            ->orderBy('year', \SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult());
    }

    /**
     * @return list<array{dayStart: int|string, temperature: float|int|string}>
     */
    public function findAverageTemperaturesByDayFor(Account $account, int $from, int $until): array
    {
        return array_values($this->activityPeriodQuery($account, $from, $until)
            ->select('t.time - MOD(MOD(t.time, 86400) + 86400, 86400) AS dayStart, AVG(t.temperature) AS temperature')
            ->andWhere('t.temperature IS NOT NULL')
            ->groupBy('dayStart')
            ->orderBy('dayStart', \SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult());
    }

    private function weatherPeriodQuery(Account $account, ?int $sport, ?int $from, ?int $until): QueryBuilder
    {
        $query = $this->activityPeriodQuery($account, $from, $until);
        if ($sport !== null) {
            $query->andWhere('t.sport = :sport')->setParameter('sport', $sport);
        }

        return $query;
    }

    /**
     * @return iterable<int> Activity calendar days, most recent first.
     */
    public function iterateActivityDaysFor(Account $account, int $sport, int $until): iterable
    {
        $rows = $this->activityPeriodQuery($account, null, $until)
            ->select('t.time - MOD(MOD(t.time, 86400) + 86400, 86400) AS dayStart')
            ->andWhere('t.sport = :sport')
            ->setParameter('sport', $sport)
            ->groupBy('dayStart')
            ->orderBy('dayStart', \SortDirection::Descending)
            ->getQuery()
            ->toIterable();

        foreach ($rows as $row) {
            yield (int) $row['dayStart'];
        }
    }

    /**
     * @param list<int> $sportIds
     * @return iterable<array{sport: int, dayStart: int, distance: float, duration: float, elevation: float, trimp: float}> [km], [s] and [m], one row per sport and calendar day
     */
    public function findDailyTotalsFor(Account $account, array $sportIds): iterable
    {
        $rows = $this->activityPeriodQuery($account, null, null)
            ->select('IDENTITY(t.sport) AS sport, t.time - MOD(MOD(t.time, 86400) + 86400, 86400) AS dayStart, SUM(t.distance) AS distance, SUM(t.s) AS duration, SUM(t.elevation) AS elevation, SUM(t.trimp) AS trimp')
            ->andWhere('t.sport IN (:sports)')
            ->setParameter('sports', $sportIds)
            ->groupBy('t.sport, dayStart')
            ->getQuery()
            ->toIterable();

        foreach ($rows as $row) {
            yield [
                'sport' => (int) $row['sport'],
                'dayStart' => (int) $row['dayStart'],
                'distance' => (float) $row['distance'],
                'duration' => (float) $row['duration'],
                'elevation' => (float) $row['elevation'],
                'trimp' => (float) $row['trimp'],
            ];
        }
    }

    private function activityPeriodQuery(Account $account, ?int $from, ?int $until): QueryBuilder
    {
        $query = $this->createQueryBuilder('t')
            ->where('t.account = :account')
            ->setParameter('account', $account);

        if ($from !== null) {
            $query->andWhere('t.time >= :from')->setParameter('from', $from);
        }

        if ($until !== null) {
            $query->andWhere('t.time < :until')->setParameter('until', $until);
        }

        return $query;
    }

    /**
     * Return daily TRIMP totals for an account. Training timestamps are stored
     * as timezone-neutral UTC values, so UTC dates match the legacy grouping.
     *
     * @return list<array{day: string, trimp: float}>
     */
    public function findDailyTrimpForAccount(Account $account, ?int $from = null, ?int $to = null): array
    {
        $queryBuilder = $this->createQueryBuilder('t')
            ->select('t.time AS time, t.trimp AS trimp')
            ->where('t.account = :account')
            ->setParameter('account', $account)
            ->orderBy('t.time', \SortDirection::Ascending);

        if ($from !== null) {
            $queryBuilder->andWhere('t.time >= :from')->setParameter('from', $from);
        }

        if ($to !== null) {
            $queryBuilder->andWhere('t.time <= :to')->setParameter('to', $to);
        }

        $totals = [];

        foreach ($queryBuilder->getQuery()->toIterable() as $row) {
            $day = gmdate('Y-m-d', (int) $row['time']);
            $totals[$day] = ($totals[$day] ?? 0.0) + (float) ($row['trimp'] ?? 0);
        }

        $result = [];

        foreach ($totals as $day => $trimp) {
            $result[] = [
                'day' => $day,
                'trimp' => $trimp,
            ];
        }

        return $result;
    }

    /**
     * Fetch bounded shape-plot inputs for one account, preserving the legacy
     * duration-weighted VO2max calculation and including TRIMP from all sports.
     * Activity calendar dates use the supplied timezone, defaulting to UTC for
     * existing callers.
     *
     * @return list<array{
     *     day: string,
     *     trimp: float,
     *     distance: float,
     *     vo2max_weighted: float,
     *     vo2max_sum_time: float,
     *     is_running: bool
     * }>
     */
    public function findShapePlotTrainingData(
        Account $account,
        int $runningSportId,
        int $fromTimestamp,
        int $toTimestamp,
        bool $withElevation,
        ?DateTimeZone $timezone = null
    ): array {
        $vo2maxColumn = $withElevation ? 'vo2maxWithElevation' : 'vo2max';
        $timezone ??= new DateTimeZone('UTC');

        $rows = $this->createQueryBuilder('t')
            ->select('t.time AS time, t.trimp AS trimp, t.distance AS distance')
            ->addSelect('t.s AS duration, t.useVO2max AS useVO2max')
            ->addSelect('t.' . $vo2maxColumn . ' AS vo2max')
            ->addSelect('IDENTITY(t.sport) AS sport_id')
            ->where('t.account = :account')
            ->andWhere('t.time BETWEEN :fromTimestamp AND :toTimestamp')
            ->setParameter('account', $account)
            ->setParameter('fromTimestamp', $fromTimestamp)
            ->setParameter('toTimestamp', $toTimestamp)
            ->orderBy('t.time', \SortDirection::Ascending)
            ->getQuery()
            ->toIterable();

        $result = [];

        foreach ($rows as $row) {
            $isRunning = (int) $row['sport_id'] === $runningSportId;
            $duration = (float) ($row['duration'] ?? 0);
            $vo2max = (float) ($row['vo2max'] ?? 0);
            $useVO2max = (bool) $row['useVO2max'];

            $result[] = [
                'day' => new DateTimeImmutable('@' . $row['time'])->setTimezone($timezone)->format('Y-m-d'),
                'trimp' => (float) ($row['trimp'] ?? 0),
                'distance' => (float) ($row['distance'] ?? 0),
                'vo2max_weighted' => $isRunning && $useVO2max ? $vo2max * $duration : 0.0,
                'vo2max_sum_time' => $isRunning && $useVO2max && $vo2max > 0 ? $duration : 0.0,
                'is_running' => $isRunning,
            ];
        }

        return $result;
    }

    /**
     * Return training rows for the prognosis trend, preserving the legacy
     * VO2max duration weighting and ordering by activity date.
     *
     * @return list<array{
     *     date_age: int,
     *     date: string,
     *     distance: float,
     *     vo2max_weighted: float,
     *     vo2max_sum_time: float
     * }>
     */
    public function findPrognosisTrendHistory(Account $account, int $sportId, bool $withElevation): array
    {
        $vo2maxColumn = $withElevation ? 'vo2maxWithElevation' : 'vo2max';

        $rows = $this->createQueryBuilder('t')
            ->select('t.time AS time')
            ->addSelect('t.distance AS distance')
            ->addSelect('t.s AS duration')
            ->addSelect('t.useVO2max AS useVO2max')
            ->addSelect('t.' . $vo2maxColumn . ' AS vo2max')
            ->where('t.account = :account')
            ->andWhere('t.sport = :sport')
            ->setParameter('account', $account)
            ->setParameter('sport', $sportId)
            ->orderBy('t.time', \SortDirection::Ascending)
            ->getQuery()
            ->toIterable();

        $today = (int) floor($this->clock->now()->getTimestamp() / 86400);
        $history = [];

        foreach ($rows as $row) {
            $timestamp = (int) $row['time'];
            $duration = (float) $row['duration'];
            $vo2max = (float) ($row['vo2max'] ?? 0);
            $useVO2max = (bool) $row['useVO2max'];

            $history[] = [
                'date_age' => (int) floor($timestamp / 86400) - $today,
                'date' => gmdate('Y-m-d', $timestamp),
                'distance' => (float) ($row['distance'] ?? 0),
                'vo2max_weighted' => $duration * (int) $useVO2max * $vo2max,
                'vo2max_sum_time' => $vo2max > 0 && $useVO2max ? $duration : 0.0,
            ];
        }

        return $history;
    }

    /**
     * Return effective VO2max samples for the explanation window, preserving the
     * legacy selection of activities with a positive VO2max estimate.
     *
     * @return list<array{id: int, time: int, distance: float, vo2max: float}>
     */
    public function findEffectiveVo2maxHistoryFor(Account $account, bool $withElevation, int $fromTimestamp): array
    {
        $vo2maxColumn = $withElevation
            ? 'CASE WHEN t.vo2maxWithElevation > 0 THEN t.vo2maxWithElevation ELSE t.vo2max END'
            : 't.vo2max';

        $rows = $this->createQueryBuilder('t')
            ->select('t.id AS id, t.time AS time, t.distance AS distance')
            ->addSelect($vo2maxColumn . ' AS vo2max')
            ->where('t.account = :account')
            ->andWhere('t.time >= :fromTimestamp')
            ->andWhere('t.vo2max > 0')
            ->andWhere('t.useVO2max = 1')
            ->setParameter('account', $account)
            ->setParameter('fromTimestamp', $fromTimestamp)
            ->orderBy('t.time', \SortDirection::Ascending)
            ->addOrderBy('t.id', \SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'time' => (int) $row['time'],
            'distance' => (float) ($row['distance'] ?? 0),
            'vo2max' => (float) $row['vo2max'],
        ], $rows));
    }

    /**
     * Return running activities within the given period for the marathon shape
     * calculation. The timestamp bounds are in the storage's timezone-neutral format.
     *
     * @return list<array{id: int, time: int, distance: float}>
     */
    public function findBasicEnduranceRunsFor(Account $account, int $runningSportId, int $from, int $until): array
    {
        $rows = $this->createQueryBuilder('t')
            ->select('t.id AS id, t.time AS time, t.distance AS distance')
            ->where('t.account = :account')
            ->andWhere('t.sport = :sport')
            ->andWhere('t.time BETWEEN :from AND :until')
            ->setParameter('account', $account)
            ->setParameter('sport', $runningSportId)
            ->setParameter('from', $from)
            ->setParameter('until', $until)
            ->orderBy('t.time', \SortDirection::Ascending)
            ->addOrderBy('t.id', \SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'time' => (int) $row['time'],
            'distance' => (float) ($row['distance'] ?? 0),
        ], $rows));
    }

    /**
     * Get the best activities according to `vo2max_by_time`, at most one per distance.
     *
     * Replaces the raw SQL query of the deprecated
     * `Runalyze\Calculation\Prognosis\TopResults`, which was not compatible
     * with `ONLY_FULL_GROUP_BY`.
     *
     * @param int $sportId id of the running sport
     * @param int $numberOfResults number of distances to return
     * @param float $minimalDistanceRequired in [km]
     * @return list<TopResult>
     */
    public function findTopResults(Account $account, int $sportId, int $numberOfResults = 1, float $minimalDistanceRequired = 3.0): array
    {
        $allResults = $this->createQueryBuilder('t')
            ->select('t.time, t.distance, t.s, t.vo2maxByTime as vo2max_by_time')
            ->where('t.account = :account')
            ->andWhere('t.sport = :sport')
            ->andWhere('t.distance >= :minimalDistance')
            ->setParameter('account', $account)
            ->setParameter('sport', $sportId)
            ->setParameter('minimalDistance', $minimalDistanceRequired)
            ->orderBy('t.vo2maxByTime', \SortDirection::Descending)
            ->setMaxResults(20)
            ->getQuery()
            ->getArrayResult();

        $bestResultPerDistance = [];

        foreach ($allResults as $result) {
            $bestResultPerDistance[(string) $result['distance']] ??= $result;
        }

        return \array_slice(\array_values($bestResultPerDistance), 0, $numberOfResults);
    }

    /**
     * @return Training[]
     */
    public function findVO2maxAnalysisRaces(Account $account, int $sportId): array
    {
        $queryBuilder = $this->createQueryBuilder('t')
            ->select('partial t.{id, time, title, isTrack, distance, s, pulseAvg, vo2max, vo2maxByTime, sport}');

        return $this->joinOneToOneRelations($queryBuilder)
            ->where('t.account = :account')
            ->andWhere('raceresult.account = :account')
            ->andWhere('t.sport = :sport')
            ->andWhere('t.pulseAvg != 0')
            ->setParameter('account', $account)
            ->setParameter('sport', $sportId)
            ->orderBy('t.time', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Doctrine cannot load the inverse side of a one-to-one relation lazily. Without these joins, it sends one query
     * per activity and relation and loads the complete measurement series.
     */
    private function joinOneToOneRelations(QueryBuilder $queryBuilder): QueryBuilder
    {
        foreach (['trackdata', 'swimdata', 'hrv', 'raceresult'] as $relation) {
            $queryBuilder->leftJoin('t.' . $relation, $relation)
                ->addSelect('partial ' . $relation . '.{activity, account}');
        }

        return $queryBuilder;
    }

    public function isPossibleDuplicate(Training $activity): bool
    {
        if (! $activity->hasAccount() || ! is_numeric($activity->getAccount()->getId()) || $activity->getActivityId() === null) {
            return false;
        }

        return $this->createQueryBuilder('t')
            ->select('1')
            ->where('t.account = :account AND t.activityId = :id')
            ->setParameter('account', $activity->getAccount())
            ->setParameter('id', $activity->getActivityId())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    public function getIdOfNextActivity(Training $activity): ?int
    {
        return $this->getIdOfNextActivityForAccount($activity->getAccount(), $activity->getId(), $activity->getTime());
    }

    public function getIdOfPreviousActivity(Training $activity): ?int
    {
        return $this->getIdOfPreviousActivityForAccount($activity->getAccount(), $activity->getId(), $activity->getTime());
    }

    public function getIdOfNextActivityForAccount(Account $account, ?int $activityId, int $time): ?int
    {
        return $this->getIdOfAdjacentActivity($account, $activityId, $time, \SortDirection::Ascending);
    }

    public function getIdOfPreviousActivityForAccount(Account $account, ?int $activityId, int $time): ?int
    {
        return $this->getIdOfAdjacentActivity($account, $activityId, $time, \SortDirection::Descending);
    }

    private function getIdOfAdjacentActivity(Account $account, ?int $activityId, int $time, \SortDirection $direction): ?int
    {
        $comparison = $direction === \SortDirection::Ascending ? '>' : '<';

        return $this->createQueryBuilder('t')
            ->select('t.id')
            ->where('t.account = :account')
            ->andWhere('(t.time ' . $comparison . ' :time AND t.id != :id) OR (t.time = :time AND t.id ' . $comparison . ' :id)')
            ->setParameter('account', $account)
            ->setParameter('id', $activityId)
            ->setParameter('time', $time)
            ->orderBy('t.time', $direction)
            ->addOrderBy('t.id', $direction)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult(AbstractQuery::HYDRATE_SINGLE_SCALAR);
    }

    /**
     * @return list<int|numeric-string>
     */
    public function getActiveYearsFor(Account $account, ?int $sportid = null, ?int $minimumActivities = null): array
    {
        $queryBuilder = $this->getEntityManager()->createQueryBuilder()
            ->select('YEAR(FROM_UNIXTIME(t.time)) AS year')
            ->from(Training::class, 't')
            ->where('t.account = :account')
            ->setParameter('account', $account->getId())
            ->addGroupBy('year');

        if ($sportid !== null) {
            $queryBuilder
                ->andWhere('t.sport = :sportid')
                ->setParameter('sportid', $sportid);
        }

        if ($minimumActivities !== null) {
            $queryBuilder
                ->having('COUNT(IDENTITY(t.sport)) >= :minimum')
                ->setParameter('minimum', $minimumActivities);
        }

        return $queryBuilder->getQuery()
            ->getResult('COLUMN_HYDRATOR');
    }

    /**
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function getNumberOfActivitiesFor(Account $account, ?int $year = null, ?int $sportid = null): int
    {
        $queryBuilder = $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(1) as num')
            ->from(Training::class, 't')
            ->where('t.account = :account')
            ->setParameter('account', $account->getId());

        if ($year !== null) {
            $queryBuilder
                ->andWhere('t.time BETWEEN :startTime and :endTime')
                ->setParameter('startTime', gmmktime(0, 0, 0, 1, 1, $year))
                ->setParameter('endTime', gmmktime(23, 59, 59, 12, 31, $year));
        }

        if ($sportid !== null) {
            $queryBuilder
                ->andWhere('t.sport = :sportid')
                ->setParameter('sportid', $sportid);
        }

        return (int) $queryBuilder->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<int|numeric-string>
     */
    public function getTypesWithTraining(Account $account): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder();
        $queryBuilder = $qb
            ->select('IDENTITY(t.type)')
            ->from(Training::class, 't')
            ->where('t.account = :account')
            ->andWhere($qb->expr()->isNotNull('t.type'))
            ->addGroupBy('t.type')
            ->setParameter('account', $account->getId());

        return $queryBuilder->getQuery()
            ->getResult('COLUMN_HYDRATOR');
    }

    /**
     * @return list<int|numeric-string>
     */
    public function getSportsWithTraining(Account $account): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder();
        $queryBuilder = $qb
            ->select('IDENTITY(t.sport)')
            ->from(Training::class, 't')
            ->where('t.account = :account')
            ->andWhere($qb->expr()->isNotNull('t.sport'))
            ->addGroupBy('t.sport')
            ->setParameter('account', $account->getId());

        return $queryBuilder->getQuery()
            ->getResult('COLUMN_HYDRATOR');
    }

    /**
     * @return list<array{year: int|numeric-string, month: int|numeric-string, value: int|float|numeric-string|null}>
     */
    public function getMonthlyStatsFor(Account $account, ?string $column = null, ?int $sportid = null): array
    {
        $queryBuilder = $this->getEntityManager()->createQueryBuilder()
            ->select(
                'YEAR(FROM_UNIXTIME(t.time)) AS year',
                'MONTH(FROM_UNIXTIME(t.time)) AS month'
            )
            ->from(Training::class, 't')
            ->where('t.account = :account')
            ->setParameter('account', $account->getId())
            ->addGroupBy('year')
            ->addGroupBy('month');

        if ($column !== null) {
            $queryBuilder->addSelect('SUM(t.' . $column . ') AS value');
        } else {
            $queryBuilder->addSelect('SUM(1) AS value');
        }

        if ($sportid !== null) {
            $queryBuilder
                ->andWhere('t.sport = :sportid')
                ->setParameter('sportid', $sportid);
        }

        return array_values($queryBuilder->getQuery()->getArrayResult());
    }

    public function findForAccount(int $activityId, int $accountId): ?Training
    {
        return $this->findOneBy([
            'id' => $activityId,
            'account' => $accountId,
        ]);
    }

    public function getAccountStatistics(Account $account, bool $onlyPublic = false): AccountStatistics
    {
        $statistics = new AccountStatistics();

        $queryBuilder = $this->getEntityManager()->createQueryBuilder()
            ->select(
                'COUNT(1) as num',
                'SUM(t.distance) as distance',
                'SUM(t.s) as duration'
            )
            ->from(Training::class, 't')
            ->where('t.account = :account')
            ->setParameter('account', $account->getId());

        if ($onlyPublic) {
            $queryBuilder->andWhere('t.isPublic = 1');
        }

        $dataForAccount = $queryBuilder->getQuery()
            ->getOneOrNullResult();

        if ($dataForAccount !== null) {
            $statistics->setNumberOfActivities((int) $dataForAccount['num']);
            $statistics->setTotalDistance((float) $dataForAccount['distance']);
            $statistics->setTotalDuration((float) $dataForAccount['duration']);
        }

        return $statistics;
    }

    /**
     * @return iterable<array{s: float|int, time: int, distance: float|int, geohashes: string|null}>
     */
    public function iteratePosterActivities(Account $account, Sport $sport, int $year): iterable
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select(
                't.s',
                't.time',
                't.distance',
                'r.geohashes'
            )
            ->from(Training::class, 't')
            ->join('t.route', 'r')
            ->where('t.account = :account')
            ->andWhere('t.sport = :sport')
            ->andWhere('t.distance > 0')
            ->andWhere('t.time BETWEEN :startTime and :endTime')
            ->setParameter('account', $account->getId())
            ->setParameter('sport', $sport->getId())
            ->setParameter('startTime', gmmktime(0, 0, 0, 1, 1, $year))
            ->setParameter('endTime', gmmktime(23, 59, 59, 12, 31, $year))
            ->getQuery()
            ->toIterable([], Query::HYDRATE_SCALAR);
    }

    /**
     * @return array{num: int|numeric-string, total_distance: int|float|numeric-string|null, min_distance: int|float|numeric-string|null, max_distance: int|float|numeric-string|null}
     */
    public function getStatsForPoster(Account $account, Sport $sport, int $year): array
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select(
                'COUNT(t.id) as num',
                'SUM(t.distance) as total_distance',
                'MIN(t.distance) as min_distance',
                'MAX(t.distance) as max_distance'
            )
            ->from(Training::class, 't')
            ->where('t.account = :account')
            ->andWhere('t.sport = :sport')
            ->andWhere('t.time BETWEEN :startTime and :endTime')
            ->setParameter('account', $account->getId())
            ->setParameter('sport', $sport->getId())
            ->setParameter('startTime', gmmktime(0, 0, 0, 1, 1, $year))
            ->setParameter('endTime', gmmktime(23, 59, 59, 12, 31, $year))
            ->getQuery()
            ->getSingleResult(Query::HYDRATE_ARRAY);
    }

    public function accountHasLockedTrainings(Account $account): bool
    {
        return $this->createQueryBuilder('t')
            ->select('t.id')
            ->setMaxResults(1)
            ->where('t.account = :accountid AND t.lock = 1')
            ->setParameter('accountid', $account->getId())
            ->getQuery()
            ->getOneOrNullResult(AbstractQuery::HYDRATE_SCALAR) !== null;
    }

    /**
     * @param int $from first second in the storage's timezone-neutral format
     * @param int $until first second after the period
     * @return list<ActivitySummary> in chronological order, with routes
     */
    public function findSummariesBetween(Account $account, int $from, int $until): array
    {
        $rows = $this->summaryQuery($this->activityPeriodQuery($account, $from, $until))
            ->leftJoin('t.route', 'r', 'WITH', 'r.account = :account')
            ->addSelect('r.geohashes AS geohashes')
            ->orderBy('t.time', \SortDirection::Ascending)
            ->addOrderBy('t.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return array_map($this->createSummary(...), array_values($rows));
    }

    /**
     * @return list<ActivitySummary> newest first, without routes
     */
    public function findLatestSummaries(Account $account, int $limit): array
    {
        $rows = $this->summaryQuery($this->activityPeriodQuery($account, null, null))
            ->orderBy('t.time', \SortDirection::Descending)
            ->addOrderBy('t.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return array_map($this->createSummary(...), array_values($rows));
    }

    /**
     * The months are determined here, because the time zone of the database does not fit to the stored times.
     *
     * @param int $from first second in the storage's timezone-neutral format
     * @param int $until first second after the period
     * @return array<string, float> [km] by month as Y-m
     */
    public function findMonthlyDistances(Account $account, int $sportId, int $from, int $until): array
    {
        $rows = $this->activityPeriodQuery($account, $from, $until)
            ->select('t.time AS time, t.distance AS distance')
            ->andWhere('t.sport = :sport')
            ->andWhere('t.distance > 0')
            ->setParameter('sport', $sportId)
            ->getQuery()
            ->toIterable();
        $distances = [];

        foreach ($rows as $row) {
            $month = gmdate('Y-m', (int) $row['time']);
            $distances[$month] = ($distances[$month] ?? 0.0) + (float) $row['distance'];
        }

        return $distances;
    }

    private function summaryQuery(QueryBuilder $query): QueryBuilder
    {
        return $query
            ->select('t.id AS id, t.title AS title, t.time AS time, t.s AS duration, t.distance AS distance')
            ->addSelect('t.pulseAvg AS heartRate, t.elevation AS elevation, t.trimp AS trimp')
            ->addSelect('s.id AS sportId, s.name AS sportName, s.img AS sportIcon, s.speed AS paceUnit, y.name AS typeName')
            ->innerJoin('t.sport', 's', 'WITH', 's.account = :account')
            ->leftJoin('t.type', 'y', 'WITH', 'y.account = :account');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function createSummary(array $row): ActivitySummary
    {
        return new ActivitySummary(
            (int) $row['id'],
            (string) ($row['title'] ?: ($row['typeName'] ?: $row['sportName'])),
            new LocalTime((int) $row['time']),
            (int) $row['sportId'],
            (string) $row['sportName'],
            (string) $row['sportIcon'],
            PaceUnit::tryFrom((int) $row['paceUnit']) ?? PaceUnit::KilometerPerHour,
            (float) $row['duration'],
            $row['distance'] === null ? null : (float) $row['distance'],
            $row['heartRate'] === null ? null : (int) $row['heartRate'],
            $row['elevation'] === null ? null : (int) $row['elevation'],
            $row['trimp'] === null ? null : (int) $row['trimp'],
            $row['geohashes'] ?? null
        );
    }

    /**
     * @return Training[]
     */
    public function getLatestActivities(Account $account, int $limit = 20, bool $onlyPublic = false): array
    {
        $queryBuilder = $this->createQueryBuilder('t')
            ->select('t')
            ->where('t.account = :accountid')
            ->setParameter('accountid', $account->getId())
            ->orderBy('t.time', \SortDirection::Descending)
            ->setMaxResults($limit);

        if ($onlyPublic) {
            $queryBuilder->andWhere('t.isPublic = 1');
        }

        return $queryBuilder->getQuery()
            ->getResult();
    }

    /**
     * @return Training[]
     */
    public function getLatestPublicActivities(Account $account, int $limit = 20): array
    {
        return $this->getLatestActivities($account, $limit, true);
    }

    /**
     * @param int[] $ids
     * @return Training[]
     */
    public function getPartialEntitiesForPreview(array $ids, Account $account, int $limit = 20): array
    {
        $queryBuilder = $this->createQueryBuilder('t')
            ->select('partial t.{id, time, s, distance, pulseAvg, splits, route, title, sport, type}');

        $this->joinOneToOneRelations($queryBuilder)
            ->where('t.account = :accountid')
            ->setParameter('accountid', $account->getId());

        if ($ids === []) {
            $queryBuilder->orderBy('t.time', \SortDirection::Descending)
                ->setMaxResults($limit);
        } else {
            $queryBuilder->andWhere('t.id IN(:ids)')
                ->setParameter('ids', $ids);
        }

        return $queryBuilder->getQuery()
            ->getResult();
    }

    /**
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function getStartTime(Account $account, bool $onlyPublic = false): ?int
    {
        $query = $this->createQueryBuilder('t')
            ->select('MIN(t.time)')
            ->where('t.account = :account')
            ->andWhere('t.time != 0')
            ->setParameter('account', $account->getId());

        if ($onlyPublic) {
            $query->andWhere('t.isPublic = 1');
        }

        $result = $query->getQuery()->getSingleScalarResult();

        return $result === null ? null : (int) $result;
    }

    public function calculateVO2maxShape(Account $account, VO2max $configuration, int $sportId, int $timestamp): float
    {
        $vo2maxColumn = $configuration->useCorrectionForElevation() ? 'vo2maxWithElevation' : 'vo2max';

        $result = $this->createQueryBuilder('t')
            ->select([
                'SUM(t.s * t.useVO2max * t.' . $vo2maxColumn . ') as value',
                'SUM(CASE WHEN t.' . $vo2maxColumn . ' > 0 THEN t.s * t.useVO2max ELSE 0 END) as ssum',
            ])
            ->where('t.account = :account')
            ->andWhere('t.time BETWEEN :timeStart AND :timeEnd')
            ->andWhere('t.sport = :sport')
            ->setParameter('account', $account->getId())
            ->setParameter('timeStart', $timestamp - $configuration->getNumberOfDaysToConsider() * 86400)
            ->setParameter('timeEnd', $timestamp)
            ->setParameter('sport', $sportId)
            ->groupBy('t.account')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult(AbstractQuery::HYDRATE_SCALAR);

        if ($result === null || (float) $result['ssum'] === 0.0) {
            return 0.0;
        }

        return round((float) $result['value'] / (float) $result['ssum'], 5);
    }

    public function calculateMarathonShape(Account $account, BasicEndurance $configuration, float $effectiveVO2max, int $sportId, int $timestamp, ?int $timestampOfFirstActivity = null): int
    {
        $numberOfDaysSinceFirstActivity = match ($timestampOfFirstActivity) {
            null => null,
            0 => 0,
            default => intdiv(abs($timestampOfFirstActivity - $timestamp), 86400),
        };
        $startTimeForLongJogs = $timestamp - $configuration->getDaysToConsiderForLongJogs() * 86400;
        $startTimeForWeeklyMileage = $timestamp - $configuration->getDaysToConsiderForWeeklyMileage($numberOfDaysSinceFirstActivity) * 86400;
        $marathonShape = new MarathonShape($effectiveVO2max, $configuration);

        $result = $this->createQueryBuilder('t')
            ->select([
                'SUM(CASE WHEN t.time >= :timeStartWeek THEN t.distance ELSE 0 END) as km',
                'SUM(
                    CASE WHEN
                        t.distance > :minLongJog AND t.time >= :timeStartLongJog
                    THEN
                        (2 - :weight * ROUND((:timeEnd - t.time) / 86400 - 0.5) )
                        * ((t.distance - :minLongJog) / :longJogTarget)
                        * ((t.distance - :minLongJog) / :longJogTarget)
                    ELSE 0
                    END
                ) as points',
            ])
            ->where('t.account = :account')
            ->andWhere('t.time BETWEEN :timeStart AND :timeEnd')
            ->andWhere('t.sport = :sport')
            ->setParameter('account', $account->getId())
            ->setParameter('timeStart', min($startTimeForLongJogs, $startTimeForWeeklyMileage))
            ->setParameter('timeStartWeek', $startTimeForWeeklyMileage)
            ->setParameter('timeStartLongJog', $startTimeForLongJogs)
            ->setParameter('timeEnd', $timestamp)
            ->setParameter('weight', 2.0 / $configuration->getDaysToConsiderForLongJogs())
            ->setParameter('minLongJog', $configuration->getMinimalDistanceForLongJog())
            ->setParameter('longJogTarget', $marathonShape->getTargetForLongJogEachWeek() - $configuration->getMinimalDistanceForLongJog())
            ->setParameter('sport', $sportId)
            ->groupBy('t.account')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult(AbstractQuery::HYDRATE_SCALAR);

        if ($result === null) {
            return 0;
        }

        $totalDistanceInTimePeriod = (float) ($result['km'] ?? 0.0);
        $totalPoints = (float) ($result['points'] ?? 0.0);

        return $marathonShape->getShapeFor($totalDistanceInTimePeriod, $totalPoints, $numberOfDaysSinceFirstActivity);
    }

    /**
     * @return int activity id
     *
     * @throws EntityNotFoundException if the sport no longer exists
     * @throws LogicException if no id was assigned
     */
    public function save(Training $training, bool $ensureThatSportAndTypeAreManaged = false): int
    {
        if ($ensureThatSportAndTypeAreManaged) {
            $this->ensureThatSportAndTypeAreManaged($training);
        }

        if ($training->getRoute() instanceof Route) {
            $this->getEntityManager()->persist($training->getRoute());
        }

        if ($training->getTrackdata() instanceof Trackdata) {
            $this->getEntityManager()->persist($training->getTrackdata());
        }

        if ($training->getSwimdata() instanceof Swimdata) {
            $this->getEntityManager()->persist($training->getSwimdata());
        }

        if ($training->getHrv() instanceof Hrv) {
            $this->getEntityManager()->persist($training->getHrv());
        }

        if ($training->getRaceresult() instanceof Raceresult) {
            $this->getEntityManager()->persist($training->getRaceresult());
        }

        $this->getEntityManager()->persist($training);
        $this->getEntityManager()->flush();

        return $training->getId() ?? throw new LogicException('The activity has no id after it was saved.');
    }

    /**
     * Releases the activity and its data series, e.g. while many activities are imported.
     */
    public function detach(Training $training): void
    {
        $entities = [
            $training->getRoute(),
            $training->getTrackdata(),
            $training->getSwimdata(),
            $training->getHrv(),
            $training->getRaceresult(),
            $training,
        ];

        foreach (array_filter($entities) as $entity) {
            $this->getEntityManager()->detach($entity);
        }
    }

    /**
     * @throws EntityNotFoundException if the sport no longer exists
     */
    public function ensureThatSportAndTypeAreManaged(Training $activity): void
    {
        $sport = $activity->getSport();
        $type = $activity->getType();

        if ($sport->getId() && ! $this->getEntityManager()->getUnitOfWork()->isInIdentityMap($sport)) {
            $activity->setSport(
                $this->getEntityManager()->find(Sport::class, $sport->getId())
                    ?? throw EntityNotFoundException::fromClassNameAndIdentifier(Sport::class, [(string) $sport->getId()])
            );
        }

        if ($type instanceof Type && $type->getId() && ! $this->getEntityManager()->getUnitOfWork()->isInIdentityMap($type)) {
            $activity->setType(
                $this->getEntityManager()->find(Type::class, $type->getId())
            );
        }
    }

    public function remove(Training $activity): void
    {
        if ($activity->getRoute() instanceof Route) {
            $this->getEntityManager()->remove($activity->getRoute());
        }

        if ($activity->getTrackdata() instanceof Trackdata) {
            $this->getEntityManager()->remove($activity->getTrackdata());
        }

        if ($activity->getSwimdata() instanceof Swimdata) {
            $this->getEntityManager()->remove($activity->getSwimdata());
        }

        if ($activity->getHrv() instanceof Hrv) {
            $this->getEntityManager()->remove($activity->getHrv());
        }

        if ($activity->getRaceresult() instanceof Raceresult) {
            $this->getEntityManager()->remove($activity->getRaceresult());
        }

        // #TSC: hacky request the lazy equipments here, so that while removing via EventListener the collection is filled
        $activity->getEquipment()
            ->count();

        $this->getEntityManager()->remove($activity);
        $this->getEntityManager()->flush();
    }
}
