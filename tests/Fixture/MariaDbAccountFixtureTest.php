<?php

declare(strict_types=1);

namespace App\Tests\Fixture;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class MariaDbAccountFixtureTest extends TestCase
{
    public function testResetsAccountsInRequiredOrder(): void
    {
        $statements = [];
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->exactly(5))
            ->method('executeStatement')
            ->willReturnCallback(static function (string $sql) use (&$statements): int {
                $statements[] = $sql;

                return 1;
            });

        MariaDbAccountFixture::reset($connection);

        $this->assertSame([
            'SET SESSION sql_mode="TRADITIONAL"',
            'DELETE FROM `runalyze_account`',
            'INSERT INTO `runalyze_account` (`id`,`username`,`mail`) VALUES(1, "test", "test@test.com")',
            'INSERT INTO `runalyze_account` (`username`,`mail`) VALUES("zero", "zero@test.com")',
            'UPDATE `runalyze_account` SET `id`=0 WHERE `username`="zero"',
        ], $statements);
    }
}
