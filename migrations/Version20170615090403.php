<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use LogicException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\ORM\EntityManagerInterface;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\ClimbScoreCalculator;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\FlatOrHillyAnalyzer;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Service\ElevationCorrection\StepwiseElevationProfileFixer;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

class Version20170615090403 extends AbstractMigration
{
    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly EntityManagerInterface $EntityManager,
        private readonly ClimbScoreCalculator $climbScoreCalculator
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

        $repo = $em->getRepository(Training::class);
        $numLocked = $this->getNumberOfLockedRoutes($em);

        $flatOrHillyAnalyzer = new FlatOrHillyAnalyzer();

        while ($numLocked > 0) {
            $activities = $repo->createQueryBuilder('t')
                ->select('partial t.{id, climbScore, percentageHilly, route}')
                ->addSelect('partial r.{id, lock, distance, elevationsOriginal, elevationsCorrected}')
                ->addSelect('partial tr.{activity, distance}')
                ->join('t.route', 'r')
                ->join('t.trackdata', 'tr')
                ->where('r.lock = 1')
                ->setMaxResults(100)
                ->getQuery();

            $batchSize = 100;
            $i = 0;
            $iterableResult = $activities->toIterable();

            foreach ($iterableResult as $row) {
                /** @var Training $activity */
                $activity = $row;

                $route = $activity->getRoute() ?? throw new LogicException('The query must only return activities with a route.');
                $trackdata = $activity->getTrackdata() ?? throw new LogicException('The query must only return activities with trackdata.');

                $this->correctSizeOfCorrectedElevationsIfRequired($route, $trackdata);

                $oldElevations = $route->getElevationsCorrected();
                $distance = $trackdata->getDistance();

                if ($oldElevations !== null && $distance !== null) {
                    $route->setElevationsCorrected((new StepwiseElevationProfileFixer(
                        5,
                        StepwiseElevationProfileFixer::METHOD_VARIABLE_GROUP_SIZE
                    ))->fixStepwiseElevations($oldElevations, $distance));
                }

                try {
                    $flatOrHillyAnalyzer->calculatePercentageHillyFor($activity);
                    $this->climbScoreCalculator->calculateFor($activity);
                } catch (\InvalidArgumentException $e) {
                    $this->write(sprintf(
                        '    <comment>Warning: Activity #%u failed. (%s)</comment>',
                        $activity->getId(),
                        $e->getMessage()
                    ));
                }

                $route->setElevationsCorrected($oldElevations);
                $route->setLock(false);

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

    protected function getNumberOfLockedRoutes(EntityManagerInterface $em): int
    {
        return (int) $em->createQueryBuilder()
            ->select('count(r.id)')
            ->where('r.lock = 1')
            ->from(Route::class, 'r')
            ->getQuery()
            ->getSingleScalarResult();
    }

    protected function correctSizeOfCorrectedElevationsIfRequired(Route $route, Trackdata $trackdata): void
    {
        $elevations = $route->getElevationsCorrected();
        $distance = $trackdata->getDistance();

        if ($elevations !== null && $distance !== null && count($elevations) > count($distance)) {
            $route->setElevationsCorrected(array_slice($elevations, 0, count($distance)));
        }
    }

    public function down(Schema $schema): void
    {
    }
}
