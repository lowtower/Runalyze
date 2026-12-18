<?php

declare(strict_types=1);

namespace App\Tests\Fixture;

use Doctrine\DBAL\Connection;
use LogicException;

final class MariaDbAccountFixture
{
    /**
     * @throws LogicException if the fixture is not enclosed in a transaction
     */
    public static function replaceLegacyAccounts(Connection $connection): void
    {
        if (! $connection->isTransactionActive()) {
            throw new LogicException('Legacy account fixtures require an active transaction.');
        }

        $connection->executeStatement('SET SESSION sql_mode="TRADITIONAL"');
        $connection->executeStatement('DELETE FROM `runalyze_account` WHERE id IN (0, 1)');
        $connection->executeStatement('INSERT INTO `runalyze_account` (`id`,`username`,`mail`) VALUES(1, "test", "test@test.com")');
        $connection->executeStatement('INSERT INTO `runalyze_account` (`username`,`mail`) VALUES("zero", "zero@test.com")');
        $connection->executeStatement('UPDATE `runalyze_account` SET `id`=0 WHERE `username`="zero"');
    }
}
