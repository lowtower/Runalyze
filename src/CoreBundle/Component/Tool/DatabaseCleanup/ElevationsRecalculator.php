<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Statement;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\AbstractData;
use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationProfileCalculator;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\ActivityView;
use Runalyze\Bundle\CoreBundle\Component\Math\NumericStringConverter;

class ElevationsRecalculator
{
    /**
     * Elevation series of all routes of a large account do not fit into memory.
     */
    public const int BATCH_SIZE = 100;

    protected int $NumberOfRoutes = 0;

    /**
     * @var array<int, array{int, int, int}> Route ID to total, ascent and descent in metres.
     */
    protected array $Results = [];

    public function __construct(
        private readonly Connection $connection,
        protected int $AccountID,
        protected string $DatabasePrefix,
        private readonly ActivityView $activityView
    ) {}

    public function run(): void
    {
        $method = $this->activityView->getElevationCalculationMethod();
        $threshold = $this->activityView->getElevationCalculationThreshold();
        $Update = $this->prepareUpdate();

        foreach (array_chunk($this->routeIds(), self::BATCH_SIZE) as $routeIds) {
            foreach ($this->routes($routeIds) as $Data) {
                $Elevation = NumericStringConverter::toNumbers(AbstractData::explode($Data['elevations']));
                $Calculator = new ElevationProfileCalculator($Elevation, $method, $threshold);
                $Calculator->calculate();

                if ($Calculator->totalElevation() != $Data['elevation'] || $Calculator->elevationUp() != $Data['elevation_up'] || $Calculator->elevationDown() != $Data['elevation_down']) {
                    $Update->bindValue('id', (int) $Data['id'], ParameterType::INTEGER);
                    $Update->bindValue('elevation', $Calculator->totalElevation(), ParameterType::INTEGER);
                    $Update->bindValue('elevation_up', $Calculator->elevationUp(), ParameterType::INTEGER);
                    $Update->bindValue('elevation_down', $Calculator->elevationDown(), ParameterType::INTEGER);
                    $Update->executeStatement();

                    $this->NumberOfRoutes++;
                }

                $this->Results[$Data['id']] = [$Calculator->totalElevation(), $Calculator->elevationUp(), $Calculator->elevationDown()];
            }
        }
    }

    protected function prepareUpdate(): Statement
    {
        $Set = [
            '`elevation` = :elevation',
            '`elevation_up` = :elevation_up',
            '`elevation_down` = :elevation_down',
        ];

        $Query = 'UPDATE `' . $this->DatabasePrefix . 'route` SET ' . implode(',', $Set) . ' WHERE `id`=:id AND `accountid`=:accountId';

        $statement = $this->connection->prepare($Query);
        $statement->bindValue('accountId', $this->AccountID, ParameterType::INTEGER);

        return $statement;
    }

    /**
     * @return list<int|string>
     */
    private function routeIds(): array
    {
        return $this->connection->fetchFirstColumn(
            'SELECT `id`
            FROM `' . $this->DatabasePrefix . 'route`
            WHERE
                `accountid`=:accountId AND
                (`elevations_original`!="" OR `elevations_corrected`!="")
            ORDER BY `id`',
            [
                'accountId' => $this->AccountID,
            ],
            [
                'accountId' => ParameterType::INTEGER,
            ]
        );
    }

    /**
     * @param list<int|string> $routeIds
     * @return list<array<string, mixed>>
     */
    private function routes(array $routeIds): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT
                `id`,
                `elevation`,
                `elevation_up`,
                `elevation_down`,
                (CASE
                    WHEN  `elevations_corrected` !=  ""
                    THEN  `elevations_corrected`
                    ELSE  `elevations_original`
                END) AS  `elevations`
            FROM `' . $this->DatabasePrefix . 'route`
            WHERE `accountid`=:accountId AND `id` IN (:routeIds)
            ORDER BY `id`',
            [
                'accountId' => $this->AccountID,
                'routeIds' => $routeIds,
            ],
            [
                'accountId' => ParameterType::INTEGER,
                'routeIds' => ArrayParameterType::INTEGER,
            ]
        );
    }

    public function numberOfRoutes(): int
    {
        return $this->NumberOfRoutes;
    }

    /**
     * @return array<int, array{int, int, int}> Route ID to total, ascent and descent in metres.
     */
    public function results(): array
    {
        return $this->Results;
    }
}
