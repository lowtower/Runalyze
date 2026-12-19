<?php

declare(strict_types=1);

namespace App\Tests\Fixture;

use Doctrine\DBAL\Connection;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class MariaDbAccountFixtureTest extends TestCase
{
    public function testReplacesOnlyLegacyAccountsInRequiredOrder(): void
    {
        $statements = [];
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects($this->exactly(5))
            ->method('executeStatement')
            ->willReturnCallback(static function (string $sql) use (&$statements): int {
                $statements[] = $sql;

                return 1;
            });

        MariaDbAccountFixture::replaceLegacyAccounts($connection);

        $this->assertSame([
            'SET SESSION sql_mode="TRADITIONAL"',
            'DELETE FROM `runalyze_account` WHERE id IN (0, 1)',
            'INSERT INTO `runalyze_account` (`id`,`username`,`mail`) VALUES(1, "test", "test@test.com")',
            'INSERT INTO `runalyze_account` (`username`,`mail`) VALUES("zero", "zero@test.com")',
            'UPDATE `runalyze_account` SET `id`=0 WHERE `username`="zero"',
        ], $statements);
    }

    public function testRejectsReplacementOutsideATransaction(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(false);
        $connection->expects($this->never())->method('executeStatement');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Legacy account fixtures require an active transaction.');

        MariaDbAccountFixture::replaceLegacyAccounts($connection);
    }
}
