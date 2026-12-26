<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Component\Math\NumericStringConverter;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\InvalidDataException;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\NegativeDistanceStepFilter;
use Runalyze\Bundle\CoreBundle\Services\Import\Filter\NegativeTimeStepFilter;

class Version20171104230424 extends AbstractMigration
{
    private const int BATCH_SIZE = 50;

    /**
     * @var bool
     */
    protected $LogFixes = false;

    /**
     * @var NegativeTimeStepFilter
     */
    protected $NegativeTimeStepFilter;

    /**
     * @var NegativeDistanceStepFilter
     */
    protected $NegativeDistanceStepFilter;

    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly string $DatabasePrefix
    ) {
        parent::__construct($connection, $logger);
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->NegativeTimeStepFilter = new NegativeTimeStepFilter();
        $this->NegativeDistanceStepFilter = new NegativeDistanceStepFilter(0.1);

        $lastActivityId = 0;

        while ($activities = $this->fetchActivitiesWithLockedRoute($lastActivityId)) {
            foreach ($activities as $activity) {
                $lastActivityId = (int) $activity['id'];
                $this->updateActivity($activity);
            }
        }

        $this->connection->executeStatement(sprintf('UPDATE `%sroute` SET `lock` = 0 WHERE `lock` = 1', $this->DatabasePrefix));
        $this->connection->executeStatement(sprintf('UPDATE `%strackdata` SET `lock` = 0 WHERE `lock` = 1', $this->DatabasePrefix));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchActivitiesWithLockedRoute(int $lastActivityId): array
    {
        return $this->connection->fetchAllAssociative(sprintf(
            'SELECT t.`id`, t.`routeid`, r.`elevations_corrected`, tr.`time`, tr.`distance`, tr.`cadence`, tr.`heartrate`
                FROM `%1$straining` t
                INNER JOIN `%1$sroute` r ON r.`id` = t.`routeid`
                INNER JOIN `%1$strackdata` tr ON tr.`activityid` = t.`id`
                WHERE (r.`lock` = 1 OR t.`lock` = 1) AND t.`id` > ?
                ORDER BY t.`id`
                LIMIT %2$d',
            $this->DatabasePrefix,
            self::BATCH_SIZE
        ), [$lastActivityId]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function updateActivity(array $row): void
    {
        $trackdata = new Trackdata()
            ->setTime($this->toArray($row['time']))
            ->setDistance($this->toArray($row['distance']))
            ->setCadence($this->toArray($row['cadence']))
            ->setHeartrate($this->toArray($row['heartrate']));
        $route = new Route()->setElevationsCorrected($this->toArray($row['elevations_corrected']));

        if (! $trackdata->hasTime() && ! $trackdata->hasDistance()) {
            return;
        }

        $this->fixActivity((int) $row['id'], $trackdata, $route);

        $this->connection->update('`' . $this->DatabasePrefix . 'trackdata`', [
            '`time`' => $this->toString($trackdata->getTime()),
            'distance' => $this->toString($trackdata->getDistance()),
            'cadence' => $this->toString($trackdata->getCadence()),
            'heartrate' => $this->toString($trackdata->getHeartrate()),
        ], [
            'activityid' => $row['id'],
        ]);
        $this->connection->update('`' . $this->DatabasePrefix . 'route`', [
            'elevations_corrected' => $this->toString($route->getElevationsCorrected()),
        ], [
            'id' => $row['routeid'],
        ]);
    }

    /**
     * @return array<int, float|int|null>|null
     */
    private function toArray(mixed $value): ?array
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return NumericStringConverter::toNumbers(explode('|', $value));
    }

    /**
     * @param array<int, float|int|null>|null $values
     */
    private function toString(?array $values): ?string
    {
        return $values === null || $values === [] ? null : implode('|', $values);
    }

    protected function fixActivity(int $activityId, Trackdata $trackData, Route $route): void
    {
        $expectedSize = $trackData->hasTime() ? count($trackData->getTime() ?? []) : count($trackData->getDistance() ?? []);

        $time = $trackData->getTime();

        if ($time !== null && $time !== []) {
            if (min($time) < 0) {
                $this->logMessage(sprintf('#%u: time array removed (negative time).', $activityId));
                $trackData->setTime();
            } else {
                $dataContainer = new ActivityDataContainer();
                $dataContainer->ContinuousData->Time = $time;

                try {
                    $this->NegativeTimeStepFilter->filter($dataContainer, true);
                } catch (InvalidDataException) {
                    $this->logMessage(sprintf('#%u: time array removed (negative time step).', $activityId));
                    $trackData->setTime();
                }
            }
        }

        $distance = $trackData->getDistance();

        if ($distance !== null && $distance !== []) {
            $thereWasAFix = false;

            foreach ($distance as $i => $dist) {
                if ($i > 0 && $dist == 0.0 && $distance[$i - 1] > 0.0) {
                    $thereWasAFix = true;
                    $distance[$i] = $distance[$i - 1];
                }
            }

            if ($thereWasAFix) {
                $this->logMessage(sprintf('#%u: distance array fixed (empty distance).', $activityId));
                $trackData->setDistance($distance);
            }

            $dataContainer = new ActivityDataContainer();
            $dataContainer->ContinuousData->Distance = $distance;

            try {
                $this->NegativeDistanceStepFilter->filter($dataContainer, false);

                /** @var array<int, float|int|null> $filteredDistance */
                $filteredDistance = $dataContainer->ContinuousData->Distance;

                if ($distance != $filteredDistance) {
                    $trackData->setDistance($filteredDistance);
                    $this->logMessage(sprintf('#%u: distance array fixed (negative distance step).', $activityId));
                }
            } catch (InvalidDataException) {
                $this->logMessage(sprintf('#%u: distance array removed (negative distance step).', $activityId));
                $trackData->setDistance();
            }
        }

        $cadence = $trackData->getCadence();

        if ($cadence !== null && $cadence !== []) {
            $numCadence = count($cadence);

            if ($numCadence !== $expectedSize) {
                if ($numCadence === $expectedSize + 1) {
                    $cadence = array_slice($cadence, 1);
                    $this->logMessage(sprintf('#%u: cadence array fixed.', $activityId));
                } elseif ($numCadence === $expectedSize - 1) {
                    array_unshift($cadence, $cadence[0]);
                    $this->logMessage(sprintf('#%u: cadence array fixed.', $activityId));
                } else {
                    $cadence = null;
                    $this->logMessage(sprintf('#%u: cadence array removed.', $activityId));
                }

                $trackData->setCadence($cadence);
            }
        }

        $heartRate = $trackData->getHeartrate();

        if ($heartRate !== null && $heartRate !== []) {
            $numHeartRate = count($heartRate);

            if ($numHeartRate !== $expectedSize) {
                if ($numHeartRate === $expectedSize + 1) {
                    $heartRate = array_slice($heartRate, 1);
                    $this->logMessage(sprintf('#%u: heart rate array fixed.', $activityId));
                } elseif ($numHeartRate === $expectedSize - 1) {
                    array_unshift($heartRate, $heartRate[0]);
                    $this->logMessage(sprintf('#%u: heart rate array fixed.', $activityId));
                } else {
                    $heartRate = null;
                    $this->logMessage(sprintf('#%u: heart rate array removed.', $activityId));
                }

                $trackData->setHeartrate($heartRate);
            }
        }

        if ($route->hasElevations()) {
            $elevationsCorrected = $route->getElevationsCorrected();

            if ($elevationsCorrected !== null) {
                $numElevations = count($elevationsCorrected);

                if ($numElevations > $expectedSize) {
                    $this->logMessage(sprintf('#%u: elevations array fixed.', $activityId));
                    $route->setElevationsCorrected(array_slice($elevationsCorrected, 0, $expectedSize));
                } elseif ($numElevations < $expectedSize) {
                    $this->logMessage(sprintf('#%u: elevations array removed.', $activityId));
                    $route->setElevationsCorrected();
                }
            }
        }
    }

    protected function logMessage(string $message): void
    {
        if ($this->LogFixes) {
            $this->write($message);
        }
    }

    public function down(Schema $schema): void {}
}
