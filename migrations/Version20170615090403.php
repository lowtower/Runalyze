<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Runalyze\Parser\Common\NumericStringConverter;
use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\ClimbScoreCalculator;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\FlatOrHillyAnalyzer;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Service\ElevationCorrection\StepwiseElevationProfileFixer;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

class Version20170615090403 extends AbstractMigration
{
    private const int BATCH_SIZE = 100;

    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly ClimbScoreCalculator $climbScoreCalculator,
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
        $lastActivityId = 0;

        while ($activities = $this->fetchActivitiesWithLockedRoute($lastActivityId)) {
            foreach ($activities as $activity) {
                $lastActivityId = (int) $activity['id'];
                $this->updateActivity($activity);
            }
        }

        $this->connection->executeStatement(sprintf('UPDATE `%sroute` SET `lock` = 0 WHERE `lock` = 1', $this->DatabasePrefix));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchActivitiesWithLockedRoute(int $lastActivityId): array
    {
        return $this->connection->fetchAllAssociative(sprintf(
            'SELECT t.`id`, t.`routeid`, r.`distance` AS `route_distance`, r.`elevations_original`, r.`elevations_corrected`, tr.`distance`
                FROM `%1$straining` t
                INNER JOIN `%1$sroute` r ON r.`id` = t.`routeid`
                INNER JOIN `%1$strackdata` tr ON tr.`activityid` = t.`id`
                WHERE r.`lock` = 1 AND t.`id` > ?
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
        $distance = $this->toArray($row['distance']);
        $elevations = $this->toArray($row['elevations_corrected']);

        if ($elevations !== null && $distance !== null && count($elevations) > count($distance)) {
            $elevations = array_slice($elevations, 0, count($distance));

            $this->connection->update('`' . $this->DatabasePrefix . 'route`', [
                'elevations_corrected' => implode('|', $elevations),
            ], [
                'id' => $row['routeid'],
            ]);
        }

        if ($elevations !== null && $distance !== null) {
            $elevations = new StepwiseElevationProfileFixer(
                5,
                StepwiseElevationProfileFixer::METHOD_VARIABLE_GROUP_SIZE
            )->fixStepwiseElevations($elevations, $distance);
        }

        $route = new Route()
            ->setDistance((float) $row['route_distance'])
            ->setElevationsOriginal($this->toArray($row['elevations_original']))
            ->setElevationsCorrected($elevations);

        $activity = new Training();
        $activity->setRoute($route);
        $activity->setTrackdata(new Trackdata()->setDistance($distance));

        try {
            new FlatOrHillyAnalyzer()->calculatePercentageHillyFor($activity);
            $this->climbScoreCalculator->calculateFor($activity);
        } catch (InvalidArgumentException $e) {
            $this->write(sprintf('    <comment>Warning: Activity #%u failed. (%s)</comment>', $row['id'], $e->getMessage()));
        }

        $this->connection->update('`' . $this->DatabasePrefix . 'training`', [
            'percentage_hilly' => $activity->getPercentageHilly(),
            'climb_score' => $activity->getClimbScore(),
        ], [
            'id' => $row['id'],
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

    public function down(Schema $schema): void
    {
    }
}
