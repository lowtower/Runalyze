<?php

declare(strict_types=1);

namespace App\Tests\Fixture;

use Doctrine\DBAL\Connection;

final class MariaDbAccountFixture
{
    public static function reset(Connection $connection): void
    {
        $connection->executeStatement('SET SESSION sql_mode="TRADITIONAL"');
        $connection->executeStatement('DELETE FROM `runalyze_account`');
        self::insertAccounts($connection);
    }

    public static function insertAccounts(Connection $connection): void
    {
        $connection->executeStatement('INSERT INTO `runalyze_account` (`id`,`username`,`mail`) VALUES(1, "test", "test@test.com")');
        $connection->executeStatement('INSERT INTO `runalyze_account` (`username`,`mail`) VALUES("zero", "zero@test.com")');
        $connection->executeStatement('UPDATE `runalyze_account` SET `id`=0 WHERE `username`="zero"');
    }
}
