<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\ORM\EntityManagerInterface;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Runalyze\Parser\Activity\Common\Exception\InvalidDataException;
use Runalyze\Parser\Activity\Common\Filter\NegativeDistanceStepFilter;
use Runalyze\Parser\Activity\Common\Filter\NegativeTimeStepFilter;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

class Version20171104230424 extends AbstractMigration
{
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
        private readonly EntityManagerInterface $EntityManager
    ) {
        parent::__construct($connection, $logger);
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $em = $this->EntityManager;

        $this->NegativeTimeStepFilter = new NegativeTimeStepFilter();
        $this->NegativeDistanceStepFilter = new NegativeDistanceStepFilter(0.1);

        $repo = $em->getRepository(\Runalyze\Bundle\CoreBundle\Entity\Training::class);
        $numLocked = $this->getNumberOfLockedRoutes($em) + $this->getNumberOfLockedTrackData($em);

        while ($numLocked > 0) {
            $activities = $repo->createQueryBuilder('t')
                ->select('partial t.{id, route}')
                ->addSelect('partial r.{id, lock, elevationsCorrected}')
                ->addSelect('partial tr.{activity, account, lock, time, distance, cadence, heartrate}')
                ->join('t.route', 'r')
                ->join('t.trackdata', 'tr')
                ->where('r.lock = 1')
                ->orWhere('t.lock = 1')
                ->setMaxResults(50)
                ->getQuery();

            $batchSize = 50;
            $i = 0;
            $iterableResult = $activities->toIterable();

            foreach ($iterableResult as $row) {
                /** @var Training $activity */
                $activity = $row;

                if ($activity->hasTrackdata() && ($activity->getTrackdata()->hasTime() || $activity->getTrackdata()->hasDistance())) {
                    $this->fixActivity($activity->getTrackdata(), $activity->getRoute());
                }

                $activity->getRoute()
                    ->setLock(false);
                $activity->getTrackdata()
                    ->setLock(false);

                $em->persist($activity);

                if (($i % $batchSize) === 0) {
                    $em->flush();
                    $em->clear();
                    gc_collect_cycles();
                }

                ++$i;
            }

            $em->flush();

            $numLocked -= 100;
        }
    }

    protected function fixActivity(Trackdata $trackData, ?Route $route = null): void
    {
        $expectedSize = $trackData->hasTime() ? count($trackData->getTime()) : count($trackData->getDistance());

        $time = $trackData->getTime();

        if ($time !== null && $time !== []) {
            if (min($time) < 0) {
                $this->logMessage(sprintf('#%u: time array removed (negative time).', $trackData->getActivity()->getId()));
                $trackData->setTime();
            } else {
                $dataContainer = new ActivityDataContainer();
                $dataContainer->ContinuousData->Time = $time;

                try {
                    $this->NegativeTimeStepFilter->filter($dataContainer, true);
                } catch (InvalidDataException $e) {
                    $this->logMessage(sprintf('#%u: time array removed (negative time step).', $trackData->getActivity()->getId()));
                    $trackData->setTime();
                }
            }
        }

        if ($trackData->hasDistance()) {
            $distance = $trackData->getDistance();
            $thereWasAFix = false;

            foreach ($distance as $i => $dist) {
                if ($i > 0 && $dist == 0.0 && $distance[$i - 1] > 0.0) {
                    $thereWasAFix = true;
                    $distance[$i] = $distance[$i - 1];
                }
            }

            if ($thereWasAFix) {
                $this->logMessage(sprintf('#%u: distance array fixed (empty distance).', $trackData->getActivity()->getId()));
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
                    $this->logMessage(sprintf('#%u: distance array fixed (negative distance step).', $trackData->getActivity()->getId()));
                }
            } catch (InvalidDataException $e) {
                $this->logMessage(sprintf('#%u: distance array removed (negative distance step).', $trackData->getActivity()->getId()));
                $trackData->setDistance();
            }
        }

        if ($trackData->hasCadence()) {
            $numCadence = count($trackData->getCadence());

            if ($numCadence !== $expectedSize) {
                $cadence = $trackData->getCadence();

                if ($numCadence === $expectedSize + 1) {
                    $cadence = array_slice($cadence, 1);
                    $this->logMessage(sprintf('#%u: cadence array fixed.', $trackData->getActivity()->getId()));
                } elseif ($numCadence === $expectedSize - 1) {
                    array_unshift($cadence, $cadence[0]);
                    $this->logMessage(sprintf('#%u: cadence array fixed.', $trackData->getActivity()->getId()));
                } else {
                    $cadence = null;
                    $this->logMessage(sprintf('#%u: cadence array removed.', $trackData->getActivity()->getId()));
                }

                $trackData->setCadence($cadence);
            }
        }

        if ($trackData->hasHeartrate()) {
            $numHeartRate = count($trackData->getHeartrate());

            if ($numHeartRate !== $expectedSize) {
                $heartRate = $trackData->getHeartrate();

                if ($numHeartRate === $expectedSize + 1) {
                    $heartRate = array_slice($heartRate, 1);
                    $this->logMessage(sprintf('#%u: heart rate array fixed.', $trackData->getActivity()->getId()));
                } elseif ($numHeartRate === $expectedSize - 1) {
                    array_unshift($heartRate, $heartRate[0]);
                    $this->logMessage(sprintf('#%u: heart rate array fixed.', $trackData->getActivity()->getId()));
                } else {
                    $heartRate = null;
                    $this->logMessage(sprintf('#%u: heart rate array removed.', $trackData->getActivity()->getId()));
                }

                $trackData->setHeartrate($heartRate);
            }
        }

        if ($route instanceof \Runalyze\Bundle\CoreBundle\Entity\Route && $route->hasElevations()) {
            $elevationsCorrected = $route->getElevationsCorrected();

            if ($elevationsCorrected !== null) {
                $numElevations = count($elevationsCorrected);

                if ($numElevations > $expectedSize) {
                    $this->logMessage(sprintf('#%u: elevations array fixed.', $trackData->getActivity()->getId()));
                    $route->setElevationsCorrected(array_slice($elevationsCorrected, 0, $expectedSize));
                } elseif ($numElevations < $expectedSize) {
                    $this->logMessage(sprintf('#%u: elevations array removed.', $trackData->getActivity()->getId()));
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

    protected function getNumberOfLockedRoutes(EntityManagerInterface $em): int
    {
        return (int) $em->createQueryBuilder()
            ->select('count(r.id)')
            ->where('r.lock = 1')
            ->from(\Runalyze\Bundle\CoreBundle\Entity\Route::class, 'r')
            ->getQuery()
            ->getSingleScalarResult();
    }

    protected function getNumberOfLockedTrackData(EntityManagerInterface $em): int
    {
        return (int) $em->createQueryBuilder()
            ->select('count(t.activity)')
            ->where('t.lock = 1')
            ->from(\Runalyze\Bundle\CoreBundle\Entity\Trackdata::class, 't')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function down(Schema $schema): void
    {
    }
}
