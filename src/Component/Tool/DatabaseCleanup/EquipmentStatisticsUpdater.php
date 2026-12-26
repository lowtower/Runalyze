<?php

declare(strict_types=1);

namespace App\Component\Tool\DatabaseCleanup;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class EquipmentStatisticsUpdater
{
    public function __construct(
        private Connection $connection,
        #[Autowire(param: 'app.database_prefix')]
        private string $databasePrefix
    ) {}

    public function recalculate(int $accountId): int
    {
        return (int) $this->connection->executeStatement(
            'UPDATE `' . $this->databasePrefix . 'equipment` AS `equipment`
            INNER JOIN (
                SELECT
                    `eqp`.`id` AS `eqpid`,
                    SUM(`tr`.`distance`) AS `km`,
                    SUM(`tr`.`s`) AS `s`
                FROM `' . $this->databasePrefix . 'equipment` AS `eqp`
                LEFT JOIN `' . $this->databasePrefix . 'activity_equipment` AS `aeqp` ON `eqp`.`id` = `aeqp`.`equipmentid`
                LEFT JOIN `' . $this->databasePrefix . 'training` AS `tr` ON `aeqp`.`activityid` = `tr`.`id` AND `tr`.`accountid` = `eqp`.`accountid`
                WHERE `eqp`.`accountid` = ?
                GROUP BY `eqp`.`id`
            ) AS `new` ON `equipment`.`id` = `new`.`eqpid`
            SET
                `equipment`.`distance` = IFNULL(`new`.`km`, 0),
                `equipment`.`time` = IFNULL(`new`.`s`, 0)
            WHERE `equipment`.`accountid` = ?',
            [$accountId, $accountId],
            [ParameterType::INTEGER, ParameterType::INTEGER]
        );
    }
}
