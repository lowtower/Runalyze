<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Model\Account\UserRole;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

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

    public function testRegularUserCannotOpenSystemOrUseAccountImpersonation(): void
    {
        $this->loginClient($this->Client, $this->getDefaultAccount(), 'default');

        $this->Client->request('GET', '/admin/system');
        $this->assertStatusCode(403, $this->Client);

        $this->Client->request('POST', '/admin/accounts/' . $this->getEmptyAccount()->getId() . '/impersonate');
        $this->assertStatusCode(403, $this->Client);
    }

    public function testAdministratorCanFindUpdatesUnderSystem(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::ROLE_ADMIN);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $accounts = $this->Client->request('GET', '/admin/accounts');
        $this->assertCount(1, $accounts->filter('main[data-runalyze-dashboard-url="/dashboard"]'));
        $system = $this->Client->click($accounts->filter('nav a[href="/admin/system"]')->link());

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $system->filter('a[href="/update"]'));
    }

    #[WithEnvironmentVariable('MAINTENANCE', 'true')]
    public function testSystemDoesNotSendMenuDialogsToDashboardInMaintenance(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::ROLE_ADMIN);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $system = $this->Client->request('GET', '/admin/system');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $system->filter('main[data-runalyze-dashboard-url=""]'));
    }

    #[WithEnvironmentVariable('UPDATE_DISABLED', 'yes')]
    public function testSystemRespectsDisabledWebUpdates(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::ROLE_ADMIN);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $system = $this->Client->request('GET', '/admin/system');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $system->filter('a[href="/update"]'));

        $this->Client->request('GET', '/update');
        $this->assertStatusCode(404, $this->Client);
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
        $this->assertCount(0, $details->filter('form[action$="/impersonate"]'));
    }

    public function testAdministratorCanSwitchToAnAccountFromItsDetailsAndReturn(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::ROLE_ADMIN);
        $target = $this->getEmptyAccount()->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $details = $this->Client->request('GET', '/admin/accounts/' . $target->getId());
        $this->Client->submit($details->filter('form[action$="/impersonate"] button')->form());
        $this->assertStatusCode(303, $this->Client);

        $dashboard = $this->Client->followRedirect();
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(
            $target->getUsername(),
            self::getContainer()->get(TokenStorageInterface::class)->getToken()?->getUserIdentifier()
        );

        $this->Client->click($dashboard->filter('a[href$="_switch_user=_exit"]')->link());
        $this->assertStatusCode(302, $this->Client);
        $this->Client->request('GET', '/admin/accounts');
        $this->assertStatusCode(200, $this->Client);
    }

    public function testAdministratorNeedsConsentAndCsrfTokenToSwitchFromAccountDetails(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::ROLE_ADMIN);
        $target = $this->getEmptyAccount()->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
        $detailsPath = '/admin/accounts/' . $target->getId();

        $this->Client->request('POST', $detailsPath . '/impersonate');
        $this->assertStatusCode(403, $this->Client);

        $details = $this->Client->request('GET', $detailsPath);
        $form = $details->filter('form[action$="/impersonate"] button')->form();
        $this->getEmptyAccount()->setAllowSupport(false);
        $this->getEntityManager()->flush();

        $this->Client->submit($form);
        $this->assertStatusCode(403, $this->Client);
        $details = $this->Client->request('GET', $detailsPath);
        $this->assertCount(0, $details->filter('form[action$="/impersonate"]'));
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

        $this->Client->request('GET', '/admin/system');
        $this->assertStatusCode(403, $this->Client);

        $this->Client->request('GET', '/update');
        $this->assertStatusCode(403, $this->Client);

        $this->Client->request('POST', '/update/start');
        $this->assertStatusCode(403, $this->Client);
    }
}
