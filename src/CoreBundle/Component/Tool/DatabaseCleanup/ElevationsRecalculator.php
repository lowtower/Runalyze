<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Result;
use Doctrine\DBAL\Statement;
use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationProfileCalculator;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\ActivityView;
use Runalyze\Parser\Common\NumericStringConverter;

class ElevationsRecalculator
{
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
        $Query = $this->getQuery();

        try {
            $Update = $this->prepareUpdate();

            while (($Data = $Query->fetchAssociative()) !== false) {
                $Elevation = NumericStringConverter::toNumbers(\Runalyze\Model\Entity::explode($Data['elevations']));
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
        } finally {
            $Query->free();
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

    protected function getQuery(): Result
    {
        return $this->connection->executeQuery(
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
            WHERE
                `accountid`=:accountId AND
                (`elevations_original`!="" OR `elevations_corrected`!="")',
            [
                'accountId' => $this->AccountID,
            ],
            [
                'accountId' => ParameterType::INTEGER,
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
