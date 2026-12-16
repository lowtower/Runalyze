<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\System;

use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class DBTest extends TestCase
{
    public function testConnectDoesNotReplaceAnAlreadyEstablishedConnection(): void
    {
        $connection = \DB::getInstance();
        \DB::connect('this-host-does-not-exist.invalid', '3306', 'invalid-user', 'invalid-password', 'invalid-database');

        $this->assertSame($connection, \DB::getInstance());

        $account = $connection->query('SELECT `id` FROM `runalyze_account` WHERE `id` = 0')->fetch();

        $this->assertIsArray($account);
        $this->assertSame(0, (int) $account['id']);
    }
}
