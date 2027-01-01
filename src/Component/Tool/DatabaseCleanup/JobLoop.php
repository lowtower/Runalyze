<?php

namespace App\Component\Tool\DatabaseCleanup;

use App\Component\Account\Athlete;
use App\Component\Account\Gender;
use App\Component\Activity\ActivityCalculator;
use App\Component\Activity\BestEffort\BestEffortUpdater;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Data\RouteSeries;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\Intensity\HeartRateDistributionUpdater;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Map\ExplorerTilesUpdater;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Statement;
use RuntimeException;
use Symfony\Contracts\Translation\TranslatorInterface;

class JobLoop extends Job
{
    public const string ELEVATION = 'activityElevation';

    public const string ELEVATION_OVERWRITE = 'activityElevationOverwrite';

    public const string VO2MAX = 'activityVO2max';

    public const string TRIMP = 'activityTrimp';

    public const string BEST_EFFORTS = 'activityBestEfforts';

    public const string HEART_RATE_DISTRIBUTIONS = 'activityHeartRateDistributions';

    public const string TILES = 'activityTiles';

    /**
     * Track data of all activities of a large account do not fit into memory.
     */
    public const int BATCH_SIZE = 100;

    /**
     * @var array<int, array{int, int, int}>
     */
    protected array $ElevationResults = [];

    /**
     * @param array<string, bool|string|null> $RequestData
     */
    public function __construct(
        array $RequestData,
        private readonly Connection $connection,
        int $AccountId,
        protected string $DatabasePrefix,
        TranslatorInterface $translator,
        private readonly RunalyzeConfigurationList $configuration,
        private readonly Gender $gender
    ) {
        parent::__construct($RequestData, $AccountId, $translator);
    }

    public function run(): void
    {
        $recalculateRoutes = $this->isRequested(self::ELEVATION);
        $recalculateActivities = $this->updateSet() !== [];

        if ($recalculateRoutes) {
            $this->runRouteLoop();
        }

        if ($recalculateActivities) {
            $this->runActivityLoop();
        }

        if ($this->isRequested(self::BEST_EFFORTS)) {
            $this->calculateMissingBestEfforts();
        }

        if ($this->isRequested(self::HEART_RATE_DISTRIBUTIONS)) {
            $number = new HeartRateDistributionUpdater($this->connection, $this->DatabasePrefix)->calculateMissing($this->AccountId);

            $this->addMessage(sprintf($this->translator->trans('Heart rate distributions have been calculated for %d activities.'), $number));
        }

        if ($this->isRequested(self::TILES)) {
            $number = new ExplorerTilesUpdater($this->connection, $this->DatabasePrefix)->calculateMissing($this->AccountId);

            $this->addMessage(sprintf($this->translator->trans('Tiles have been calculated for %d routes.'), $number));
        }
    }

    private function calculateMissingBestEfforts(): void
    {
        $number = new BestEffortUpdater($this->connection, $this->DatabasePrefix)->calculateMissing($this->AccountId);

        $this->addMessage(sprintf($this->translator->trans('Best efforts have been calculated for %d activities.'), $number));
    }

    protected function runRouteLoop(): void
    {
        $Recalculator = new ElevationsRecalculator($this->connection, $this->AccountId, $this->DatabasePrefix, $this->configuration->getActivityView());
        $Recalculator->run();

        $this->ElevationResults = $Recalculator->results();

        $this->addMessage(sprintf($this->translator->trans('Elevations have been recalculated for %d routes.'), count($this->ElevationResults)));
    }

    protected function runActivityLoop(): void
    {
        $i = 0;
        $runningSport = $this->configuration->getGeneral()->getRunningSport();
        $heartRateMaximum = $this->configuration->getMaximalHeartRate();
        $vo2maxConfiguration = $this->configuration->getVO2max();

        $athlete = new Athlete(
            $this->gender,
            $this->configuration->getMaximalHeartRate(),
            $this->configuration->getRestingHeartRate()
        );

        $Update = $this->prepareUpdate();

        foreach (array_chunk($this->activityIds(), self::BATCH_SIZE) as $activityIds) {
            foreach ($this->activities($activityIds) as $Data) {
                try {
                    if ($this->isRequested(self::ELEVATION) && $this->isRequested(self::ELEVATION_OVERWRITE)) {
                        $elevation = $this->elevationsFor($Data)[0];
                        $Update->bindValue('elevation', $elevation, $elevation === null ? ParameterType::NULL : ParameterType::INTEGER);
                    }

                    if ($this->isRequested(self::VO2MAX) || $this->isRequested(self::TRIMP)) {
                        $Calculator = $this->calculatorFor($Data);
                        $calculateVO2max = ($Data['sportid'] == $runningSport);

                        if ($this->isRequested(self::VO2MAX)) {
                            $Update->bindValue('vo2max', $calculateVO2max ? $Calculator->estimateVO2maxByHeartRate($heartRateMaximum) : 0);
                            $Update->bindValue('vo2max_by_time', $calculateVO2max ? $Calculator->estimateVO2maxByTime() : 0);
                            $Update->bindValue('vo2max_with_elevation', $calculateVO2max ? $Calculator->estimateVO2maxByHeartRateWithElevation(
                                $heartRateMaximum,
                                $vo2maxConfiguration->getAdditionalDistancePerPositiveElevation(),
                                $vo2maxConfiguration->getAdditionalDistancePerNegativeElevation()
                            ) : 0);
                        }

                        if ($this->isRequested(self::TRIMP)) {
                            $Update->bindValue('trimp', (int) $Calculator->calculateTrimp($athlete, (int) $Data['fallback_heart_rate']), ParameterType::INTEGER);
                        }
                    }

                    $Update->bindValue('id', (int) $Data['id'], ParameterType::INTEGER);
                    $Update->executeStatement();
                    $i++;
                } catch (Exception|RuntimeException $exception) {
                    $this->addMessage(sprintf($this->translator->trans('There was a problem with activity %d. Error message: %s'), $Data['id'], $exception->getMessage()));
                }
            }
        }

        $this->addMessage(sprintf($this->translator->trans('%d activities have been updated.'), $i));
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function calculatorFor(array $data): ActivityCalculator
    {
        $elevations = $this->elevationsFor($data);

        return new ActivityCalculator(
            new ActivityDetails($data, $this->translator),
            new TrackSeries([
                TrackSeries::TIME => $data['trackdata_time'],
                TrackSeries::HEARTRATE => $data['trackdata_heartrate'],
            ]),
            new RouteSeries([
                RouteSeries::ELEVATION => $elevations[0],
                RouteSeries::ELEVATION_UP => $elevations[1],
                RouteSeries::ELEVATION_DOWN => $elevations[2],
            ])
        );
    }

    /**
     * @param array<string, mixed> $data activity data
     * @return array{int|numeric-string|null, int|numeric-string|null, int|numeric-string|null} Total, ascent and descent in metres.
     */
    protected function elevationsFor(array $data): array
    {
        $routeId = $data['routeid'] ?? '';
        if (isset($this->ElevationResults[$routeId])) {
            return $this->ElevationResults[$routeId];
        }

        if (isset($data['elevation']) && isset($data['elevation_up']) && isset($data['elevation_down'])) {
            return [$data['elevation'], $data['elevation_up'], $data['elevation_down']];
        }

        return [$data['training_elevation'], $data['training_elevation'], $data['training_elevation']];
    }

    protected function prepareUpdate(): Statement
    {
        $Set = $this->updateSet();

        foreach ($Set as $i => $key) {
            $Set[$i] = '`' . $key . '`=:' . $key;
        }

        $Query = 'UPDATE `' . $this->DatabasePrefix . 'training` SET ' . implode(',', $Set) . ' WHERE `id`=:id AND `accountid`=:accountId LIMIT 1';

        $statement = $this->connection->prepare($Query);
        $statement->bindValue('accountId', $this->AccountId, ParameterType::INTEGER);

        return $statement;
    }

    /**
     * @return string[]
     */
    protected function updateSet(): array
    {
        $Set = [];

        if ($this->isRequested(self::ELEVATION) && $this->isRequested(self::ELEVATION_OVERWRITE)) {
            $Set[] = 'elevation';
        }

        if ($this->isRequested(self::VO2MAX)) {
            $Set[] = 'vo2max';
            $Set[] = 'vo2max_by_time';
            $Set[] = 'vo2max_with_elevation';
        }

        if ($this->isRequested(self::TRIMP)) {
            $Set[] = 'trimp';
        }

        return $Set;
    }

    /**
     * @return list<int|string>
     */
    private function activityIds(): array
    {
        return $this->connection->fetchFirstColumn(
            'SELECT `id` FROM `' . $this->DatabasePrefix . 'training` WHERE `accountid`=:accountId ORDER BY `id`',
            [
                'accountId' => $this->AccountId,
            ],
            [
                'accountId' => ParameterType::INTEGER,
            ]
        );
    }

    /**
     * @param list<int|string> $activityIds
     * @return list<array<string, mixed>>
     */
    private function activities(array $activityIds): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT
                t.id, t.routeid, t.sportid, t.typeid, t.distance, t.s, t.pulse_avg,
                t.elevation AS training_elevation,
                r.elevation, r.elevation_up, r.elevation_down,
                td.time AS trackdata_time, td.heartrate AS trackdata_heartrate,
                CASE WHEN t.typeid > 0 THEN COALESCE(ty.hr_avg, 0) ELSE COALESCE(s.HFavg, 0) END AS fallback_heart_rate
            FROM `' . $this->DatabasePrefix . 'training` AS t
            LEFT JOIN `' . $this->DatabasePrefix . 'trackdata` AS td ON td.activityid = t.id AND td.accountid = t.accountid
            LEFT JOIN `' . $this->DatabasePrefix . 'route` AS r ON r.id = t.routeid AND r.accountid = t.accountid
            LEFT JOIN `' . $this->DatabasePrefix . 'type` AS ty ON ty.id = t.typeid AND ty.accountid = t.accountid
            LEFT JOIN `' . $this->DatabasePrefix . 'sport` AS s ON s.id = t.sportid AND s.accountid = t.accountid
            WHERE t.accountid = :accountId AND t.id IN (:activityIds)
            ORDER BY t.id',
            [
                'accountId' => $this->AccountId,
                'activityIds' => $activityIds,
            ],
            [
                'accountId' => ParameterType::INTEGER,
                'activityIds' => ArrayParameterType::INTEGER,
            ]
        );
    }
}
