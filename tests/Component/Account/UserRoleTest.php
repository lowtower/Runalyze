<?php

declare(strict_types=1);

namespace App\Tests\Component\Account;

use App\Component\Account\UserRole;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class UserRoleTest extends TestCase
{
    public function testSecurityRole(): void
    {
        $this->assertSame('ROLE_USER', UserRole::User->securityRole());
        $this->assertSame('ROLE_ADMIN', UserRole::Admin->securityRole());
    }

    public function testLabel(): void
    {
        $this->assertSame('User', UserRole::User->trans(new FakeTranslator()));
        $this->assertSame('Administrator', UserRole::Admin->trans(new FakeTranslator()));
    }
}
