<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Account;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Tests\Fake\FakeTranslator;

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
