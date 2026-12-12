<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Model\Account\UserRole;

#[Group('requiresKernel')]
#[Group('requiresClient')]
final class AdminControllerTest extends AbstractFixturesAwareWebTestCase
{
    public function testGuestIsRedirectedToLogin(): void
    {
        $this->Client->request('GET', '/admin/accounts');

        $this->assertStatusCode(302, $this->Client);
        $this->assertStringEndsWith('/login', (string) $this->Client->getResponse()->headers->get('Location'));
    }

    public function testRegularUserCannotOpenAccountDirectory(): void
    {
        $this->loginClient($this->Client, $this->getDefaultAccount(), 'default');
        $this->Client->request('GET', '/admin/accounts');

        $this->assertStatusCode(403, $this->Client);
    }

    public function testAdministratorCanSearchAndOpenAccountDetails(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::ROLE_ADMIN);
        $admin->setMail('operator@example.org');
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $list = $this->Client->request('GET', '/admin/accounts', [
            'q' => 'operator@example.org',
            'role' => 'admin',
            'status' => 'active',
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($admin->getUsername(), $list->filter('tbody tr a')->text());
        $this->assertStringNotContainsString('operator@example.org', $list->filter('tbody')->text());

        $details = $this->Client->click($list->filter('tbody tr a')->link());
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('operator@example.org', $details->filter('dd')->first()->text());
        $this->assertTrue($this->Client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    public function testImpersonatedAdministratorCannotOpenAccountDirectory(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::ROLE_ADMIN);
        $target = $this->getEmptyAccount()->setRole(UserRole::ROLE_ADMIN)->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $this->Client->request('GET', '/admin/accounts', [
            '_switch_user' => $target->getUsername(),
        ]);
        $this->assertStatusCode(302, $this->Client);
        $this->Client->followRedirect();

        $this->assertStatusCode(403, $this->Client);
    }
}
