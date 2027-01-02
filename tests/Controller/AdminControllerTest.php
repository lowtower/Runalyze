<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Account\AccountAccessManager;
use App\Component\Account\UserRole;
use App\Entity\Account;
use App\Entity\AccountAccessEvent;
use App\Repository\AccountAccessEventRepository;
use App\Repository\AccountApiTokenRepository;
use App\Security\Api\ApiTokenManager;
use App\Services\AccountFiles;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use App\Tests\Security\TwoFactor\EnablesTwoFactorTrait;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\AvailableMigration;
use Doctrine\Migrations\Metadata\AvailableMigrationsList;
use Doctrine\Migrations\Version\MigrationStatusCalculator;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

#[Group('requiresKernel')]
#[Group('requiresClient')]
final class AdminControllerTest extends AbstractFixturesAwareWebTestCase
{
    use EnablesTwoFactorTrait;

    private const string ADMIN_PASSWORD = 'administrator-password';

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

        $this->switchUser($this->Client, $this->getEmptyAccount()->getUsername());
        $this->assertStatusCode(403, $this->Client);
    }

    private function loginAdministratorWithPasswordEnteredMinutesAgo(int $minutes): Account
    {
        $admin = $this->registerUniqueAccount(self::ADMIN_PASSWORD, UserRole::Admin);
        $this->loginClient($this->Client, $admin, 'default', time() - $minutes * 60);

        return $admin;
    }

    #[TestWith(['/admin/accounts'])]
    #[TestWith(['/admin/system'])]
    #[TestWith(['/admin/terms'])]
    #[TestWith(['/admin/privacy'])]
    #[TestWith(['/update'])]
    public function testAdministrationAsksForThePasswordAgainAfterHalfAnHour(string $url): void
    {
        $this->loginAdministratorWithPasswordEnteredMinutesAgo(29);
        $this->Client->request('GET', $url);
        $this->assertStatusCode(200, $this->Client);

        $this->loginAdministratorWithPasswordEnteredMinutesAgo(31);
        $this->Client->request('GET', $url);
        $this->assertStatusCode(302, $this->Client);
        $this->assertStringEndsWith('/login', (string) $this->Client->getResponse()->headers->get('Location'));
    }

    public function testAdministratorReturnsToTheRequestedPageAfterConfirmingThePassword(): void
    {
        $admin = $this->loginAdministratorWithPasswordEnteredMinutesAgo(31);
        $this->Client->request('GET', '/admin/accounts?q=runner');
        $crawler = $this->Client->followRedirect();
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($admin->getUsername(), $crawler->filter('input[name="_username"][readonly]')->attr('value'));
        $this->assertCount(0, $crawler->filter('a[href$="/register"]'));

        $this->Client->submitForm('Confirm', [
            '_password' => 'wrong-password',
        ]);
        $crawler = $this->Client->followRedirect();
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $crawler->filter('.d-alert-error'));

        $this->Client->submitForm('Confirm', [
            '_password' => self::ADMIN_PASSWORD,
        ]);
        $this->assertStatusCode(302, $this->Client);
        $this->Client->followRedirect();

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('/admin/accounts?q=runner', $this->Client->getRequest()->getRequestUri());
    }

    public function testChangesWithOlderLoginAreNotExecuted(): void
    {
        $target = $this->getEmptyAccount()->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $admin = $this->loginAdministratorWithPasswordEnteredMinutesAgo(31);

        foreach (['suspend', 'restore'] as $action) {
            $this->Client->request('POST', '/admin/accounts/' . $target->getId() . '/' . $action);
            $this->assertStatusCode(302, $this->Client);
        }

        $this->switchUser($this->Client, $target->getUsername());
        $this->assertStatusCode(302, $this->Client);
        $this->assertStringEndsWith('/login', (string) $this->Client->getResponse()->headers->get('Location'));
        $this->assertSame(
            $admin->getUsername(),
            self::getContainer()->get(TokenStorageInterface::class)->getToken()?->getUserIdentifier()
        );
    }

    public function testMenuStillLeadsToTheAdministrationAfterHalfAnHour(): void
    {
        $this->loginAdministratorWithPasswordEnteredMinutesAgo(31);

        $dashboard = $this->Client->request('GET', '/dashboard');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $dashboard->filter('a[href="/admin"]'));
    }

    public function testOverviewSummarizesAccountsAndSystem(): void
    {
        $longAgo = new \DateTimeImmutable('-31 days')->getTimestamp();
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin)->setRegisterdate($longAgo);
        $this->getEmptyAccount()->setSuspended(true)->setRegisterdate(time())->setLastaction($longAgo);
        $this->getEntityManager()->flush();
        $total = $this->getEntityManager()->getRepository(Account::class)->count([]);
        $this->loginClient($this->Client, $admin, 'default');

        $overview = $this->Client->request('GET', '/admin');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('no-store', (string) $this->Client->getResponse()->headers->get('Cache-Control'));
        $this->assertSame('/admin', $overview->filter('nav [aria-current="page"]')->attr('href'));
        $counts = $overview->filter('.account-counts dd')->each(static fn (Crawler $count): string => trim($count->text()));
        $this->assertSame([(string) $total, '1', '1', '0', '1'], $counts);
        $this->assertSame('5.0.0', trim($overview->filter('.system-summary dd')->eq(0)->text()));
        $this->assertSame('0', trim($overview->filter('.system-summary dd')->eq(2)->text()));

        $suspended = $this->Client->click($overview->filter('.account-counts a[href$="status=suspended"]')->link());
        $this->assertCount(1, $suspended->filter('.admin-table tbody tr'));
    }

    public function testRegularUserCannotOpenOverview(): void
    {
        $this->loginClient($this->Client, $this->getDefaultAccount(), 'default');
        $this->Client->request('GET', '/admin');

        $this->assertStatusCode(403, $this->Client);
    }

    public function testAdministratorCanFindUpdatesUnderSystem(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $accounts = $this->Client->request('GET', '/admin/accounts');
        $this->assertCount(1, $accounts->filter('.admin-area[data-runalyze-dashboard-url="/dashboard"]'));
        $this->assertCount(1, $accounts->filter('#main + #panels'));
        $this->assertCount(1, $accounts->filter('.admin-area nav li.active a[aria-current="page"]'));
        $system = $this->Client->click($accounts->filter('nav a[href="/admin/system"]')->link());

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $system->filter('a[href="/update"]'));
        $this->assertCount(1, $system->filter('.system-health'));
        $this->assertStringContainsString('Application version', $system->filter('.system-health')->text());
        $this->assertStringContainsString('Failed background jobs', $system->filter('.system-health')->text());
        $this->assertStringContainsString('Pending database migrations', $system->filter('.system-health')->text());
        $this->assertStringContainsString('Directories without write access', $system->filter('.system-health')->text());
        $this->assertCount(1, $system->filter('.d-alert-warning:contains("Every host name is accepted")'));
    }

    #[TestWith([0, 0])]
    #[TestWith([2, 1])]
    public function testSystemWarnsAboutPendingMigrations(int $pending, int $expectedWarnings): void
    {
        $migrations = [];
        for ($i = 0; $i < $pending; ++$i) {
            $migrations[] = new AvailableMigration(new Version('Version' . $i), $this->createStub(AbstractMigration::class));
        }

        $calculator = $this->createStub(MigrationStatusCalculator::class);
        $calculator->method('getNewMigrations')->willReturn(new AvailableMigrationsList($migrations));
        $dependencyFactory = $this->createStub(DependencyFactory::class);
        $dependencyFactory->method('getMigrationStatusCalculator')->willReturn($calculator);
        self::getContainer()->set('doctrine.migrations.dependency_factory', $dependencyFactory);
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $system = $this->Client->request('GET', '/admin/system');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount($expectedWarnings, $system->filter('.d-alert-warning:contains("The database is not up to date.")'));
        $this->assertSame((string) $pending, trim($system->filter('.system-health dd')->eq(3)->text()));
    }

    public function testAdministratorCanSendATestMailToTheOwnAddress(): void
    {
        $admin = $this->sendTestMail();

        $this->assertEmailCount(1);
        $mail = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $mail);
        $this->assertEmailAddressContains($mail, 'To', $admin->getMail());
        $this->assertStringContainsString(
            'The test mail to ' . $admin->getMail() . ' has been sent.',
            $this->Client->followRedirect()->filter('.flash-messages .d-alert-success')->text()
        );
    }

    #[WithEnvironmentVariable('MAILER_DSN', 'smtp://127.0.0.1:1')]
    public function testUnreachableMailServerIsReported(): void
    {
        $this->sendTestMail();

        $this->assertStringContainsString(
            'The test mail could not be sent: Connection could not be established',
            $this->Client->followRedirect()->filter('.flash-messages .d-alert-error')->text()
        );
    }

    #[WithEnvironmentVariable('MAIL_SENDER', 'invalid')]
    public function testInvalidSenderAddressIsReportedWithoutBreakingTheSystemPage(): void
    {
        $this->sendTestMail();

        $this->assertStringContainsString(
            'The test mail could not be sent: Email "invalid"',
            $this->Client->followRedirect()->filter('.flash-messages .d-alert-error')->text()
        );
    }

    public function testTestMailRequiresCsrfToken(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $this->Client->request('POST', '/admin/system/test-mail');

        $this->assertStatusCode(403, $this->Client);
        $this->assertEmailCount(0);
    }

    private function sendTestMail(): Account
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $system = $this->Client->request('GET', '/admin/system');
        $this->assertStatusCode(200, $this->Client);
        $this->Client->submit($system->filter('form[action$="/test-mail"] button')->form());
        $this->assertStatusCode(303, $this->Client);

        return $admin;
    }

    #[WithEnvironmentVariable('MAINTENANCE', 'true')]
    public function testSystemDoesNotSendMenuDialogsToDashboardInMaintenance(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $system = $this->Client->request('GET', '/admin/system');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $system->filter('.admin-area[data-runalyze-dashboard-url=""]'));
        $this->assertCount(0, $system->filter('#panels'));
    }

    #[WithEnvironmentVariable('UPDATE_DISABLED', 'yes')]
    public function testSystemRespectsDisabledWebUpdates(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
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
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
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
        $this->assertCount(0, $details->filter('form[action="/switch-user"]'));
    }

    public function testAdministratorCanSwitchToAnAccountFromItsDetailsAndReturn(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount()->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $details = $this->Client->request('GET', '/admin/accounts/' . $target->getId());
        $this->Client->submit($details->filter('form[action="/switch-user"] button')->form());
        $this->assertStatusCode(302, $this->Client);

        $this->Client->followRedirect();
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(
            $target->getUsername(),
            self::getContainer()->get(TokenStorageInterface::class)->getToken()?->getUserIdentifier()
        );

        $this->exitImpersonation($this->Client);
        $this->assertStatusCode(302, $this->Client);
        $this->Client->request('GET', '/admin/accounts');
        $this->assertStatusCode(200, $this->Client);
    }

    public function testAccountSwitchIsRecordedInTheAuditOfTheSwitchedAccount(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount()->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $this->switchUser($this->Client, $target->getUsername());
        $this->assertSame(
            [AccountAccessEvent::ACTION_SWITCH_STARTED],
            array_column($this->accessEventsFor((int) $target->getId()), 'action')
        );

        $this->exitImpersonation($this->Client);
        $events = $this->accessEventsFor((int) $target->getId());
        $this->assertSame(
            [AccountAccessEvent::ACTION_SWITCH_ENDED, AccountAccessEvent::ACTION_SWITCH_STARTED],
            array_column($events, 'action')
        );
        $this->assertSame([$admin->getId(), $admin->getId()], array_column($events, 'actorId'));
        $this->assertSame([], $this->accessEventsFor((int) $admin->getId()));

        $details = $this->Client->request('GET', '/admin/accounts/' . $target->getId());
        $rows = $details->filter('.account-access-events tbody tr');
        $this->assertCount(2, $rows);
        $this->assertSame('Left the account', trim($rows->eq(0)->filter('td')->eq(0)->text()));
        $this->assertSame('Switched to the account', trim($rows->eq(1)->filter('td')->eq(0)->text()));
        $this->assertSame($admin->getUsername(), $rows->eq(1)->filter('td')->eq(1)->filter('a')->text());
    }

    public function testRejectedAccountSwitchIsNotRecorded(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount()->setAllowSupport(false);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $this->switchUser($this->Client, $target->getUsername());

        $this->assertStatusCode(403, $this->Client);
        $this->assertSame([], $this->accessEventsFor((int) $target->getId()));
    }

    public function testAccountDetailsShowTwoFactorAuthenticationAndApiTokens(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $recoveryCodes = $this->enableTwoFactor($target);
        $this->apiTokenManager()->create($target, 'Upload script');
        $this->apiTokenManager()->create($admin, 'Administrator script');
        $this->loginClient($this->Client, $admin, 'default');

        $details = $this->Client->request('GET', '/admin/accounts/' . $target->getId());

        $this->assertStatusCode(200, $this->Client);
        $twoFactor = $details->filter('dl.account-two-factor dd');
        $this->assertCount(2, $twoFactor);
        $this->assertSame((string) count($recoveryCodes), trim($twoFactor->eq(1)->text()));
        $this->assertCount(1, $details->filter('form[action$="/two-factor/disable"]'));
        $tokens = $details->filter('.account-api-tokens tbody tr');
        $this->assertCount(1, $tokens);
        $this->assertSame('Upload script', trim($tokens->filter('td')->eq(0)->text()));
        $this->assertSame('—', trim($tokens->filter('td')->eq(2)->text()));
        $this->assertCount(1, $tokens->filter('form[action*="/api-tokens/"]'));
        $this->assertStringNotContainsString('Administrator script', (string) $this->Client->getResponse()->getContent());
    }

    public function testAccountDetailsWithoutTwoFactorAuthenticationOrApiTokens(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $details = $this->Client->request('GET', '/admin/accounts/' . $target->getId());

        $this->assertSame('Two-factor authentication is not enabled.', trim($details->filter('p.account-two-factor')->text()));
        $this->assertCount(0, $details->filter('form[action$="/two-factor/disable"]'));
        $this->assertCount(0, $details->filter('.account-api-tokens'));
    }

    public function testAdministratorCanDisableTwoFactorAuthenticationWithAuditTrail(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->enableTwoFactor($target);
        $this->loginClient($this->Client, $admin, 'default');
        $detailsPath = '/admin/accounts/' . $target->getId();

        $details = $this->Client->request('GET', $detailsPath);
        $this->Client->submit($details->filter('form[action$="/two-factor/disable"] button')->form());

        $this->assertStatusCode(303, $this->Client);
        $this->getEntityManager()->clear();
        $this->assertFalse($this->twoFactorManager()->isEnabledFor($this->reloadAccount($target)));
        $this->assertSame(
            [AccountAccessEvent::ACTION_TWO_FACTOR_DISABLED],
            array_column($this->accessEventsFor((int) $target->getId()), 'action')
        );
        $details = $this->Client->followRedirect();
        $this->assertStringContainsString('Two-factor authentication has been disabled.', $details->text());
        $this->assertStringContainsString('Two-factor authentication disabled', $details->filter('.account-access-events')->text());
    }

    public function testAdministratorCanRevokeAnApiTokenWithAuditTrail(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->apiTokenManager()->create($target, 'First');
        $this->apiTokenManager()->create($target, 'Second');
        $this->loginClient($this->Client, $admin, 'default');

        $details = $this->Client->request('GET', '/admin/accounts/' . $target->getId());
        $this->Client->submit($details->filter('.account-api-tokens tbody tr')->eq(0)->filter('button')->form());

        $this->assertStatusCode(303, $this->Client);
        $this->getEntityManager()->clear();
        $remaining = self::getContainer()->get(AccountApiTokenRepository::class)->findAllForAccount($this->reloadAccount($target));
        $this->assertSame(['Second'], array_map(static fn ($token): string => $token->getName(), $remaining));
        $this->assertSame(
            [AccountAccessEvent::ACTION_API_TOKEN_REVOKED],
            array_column($this->accessEventsFor((int) $target->getId()), 'action')
        );
        $details = $this->Client->followRedirect();
        $this->assertStringContainsString('The API token has been revoked.', $details->text());
        $this->assertStringContainsString('API token revoked', $details->filter('.account-access-events')->text());
    }

    public function testAccessManagerRejectsInvalidTwoFactorAndApiTokenChanges(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $regular = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $manager = self::getContainer()->get(AccountAccessManager::class);
        $this->apiTokenManager()->create($admin, 'Administrator script');
        $adminTokenId = (int) self::getContainer()->get(AccountApiTokenRepository::class)->findAllForAccount($admin)[0]->getId();

        $this->assertFalse($manager->disableTwoFactor($regular, $admin), 'not enabled');
        $this->assertFalse($manager->revokeApiToken($regular, $admin, $adminTokenId), 'token of another account');

        $this->enableTwoFactor($regular);
        $this->apiTokenManager()->create($regular, 'Script');
        $regularTokenId = (int) self::getContainer()->get(AccountApiTokenRepository::class)->findAllForAccount($regular)[0]->getId();
        $this->assertFalse($manager->disableTwoFactor($regular, $regular), 'own account');
        $this->assertFalse($manager->revokeApiToken($regular, $regular, $regularTokenId), 'own account');

        $regular->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->assertFalse($manager->disableTwoFactor($regular, $admin), 'administrator');
        $this->assertFalse($manager->revokeApiToken($regular, $admin, $regularTokenId), 'administrator');

        $regular->setRole(UserRole::User);
        $this->getEntityManager()->flush();
        $this->assertTrue($manager->disableTwoFactor($regular, $admin));
        $this->assertTrue($manager->revokeApiToken($regular, $admin, $regularTokenId));
        $this->assertFalse($manager->revokeApiToken($regular, $admin, $regularTokenId), 'already revoked');
        $this->assertCount(1, self::getContainer()->get(AccountApiTokenRepository::class)->findAllForAccount($admin));
        $this->assertSame(
            [AccountAccessEvent::ACTION_API_TOKEN_REVOKED, AccountAccessEvent::ACTION_TWO_FACTOR_DISABLED],
            array_column($this->accessEventsFor((int) $regular->getId()), 'action')
        );
    }

    public function testTwoFactorAndApiTokensOfAdministratorsAreShownWithoutActions(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $otherAdmin = $this->getEmptyAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->enableTwoFactor($otherAdmin);
        $this->apiTokenManager()->create($otherAdmin, 'Script');
        $this->loginClient($this->Client, $admin, 'default');

        $details = $this->Client->request('GET', '/admin/accounts/' . $otherAdmin->getId());

        $this->assertCount(1, $details->filter('dl.account-two-factor'));
        $this->assertCount(1, $details->filter('.account-api-tokens tbody tr'));
        $this->assertCount(0, $details->filter('form[action$="/two-factor/disable"], form[action*="/api-tokens/"]'));
    }

    public function testDisablingTwoFactorAuthenticationRequiresCsrfToken(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->enableTwoFactor($target);
        $this->loginClient($this->Client, $admin, 'default');

        $this->Client->request('POST', '/admin/accounts/' . $target->getId() . '/two-factor/disable');

        $this->assertStatusCode(403, $this->Client);
        $this->getEntityManager()->clear();
        $this->assertTrue($this->twoFactorManager()->isEnabledFor($this->reloadAccount($target)));
    }

    public function testAdministratorCanGrantAndRevokeAdministratorRightsWithAuditTrail(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
        $detailsPath = '/admin/accounts/' . $target->getId();

        $details = $this->Client->request('GET', $detailsPath);
        $this->assertCount(0, $details->filter('form[action$="/demote"]'));
        $this->Client->submit($details->filter('form[action$="/promote"] button')->form());

        $this->assertStatusCode(303, $this->Client);
        $this->assertSame(UserRole::Admin, $this->reloadAccount($target)->getRole());
        $details = $this->Client->followRedirect();
        $this->assertStringContainsString('Administrator rights granted.', $details->text());
        $this->assertCount(0, $details->filter('form[action$="/promote"], form[action$="/suspend"]'));

        $this->Client->submit($details->filter('form[action$="/demote"] button')->form());

        $this->assertStatusCode(303, $this->Client);
        $this->assertSame(UserRole::User, $this->reloadAccount($target)->getRole());
        $this->assertSame(
            [AccountAccessEvent::ACTION_DEMOTED, AccountAccessEvent::ACTION_PROMOTED],
            array_column($this->accessEventsFor((int) $target->getId()), 'action')
        );
        $audit = $this->Client->followRedirect()->filter('.account-access-events')->text();
        $this->assertStringContainsString('Administrator rights granted', $audit);
        $this->assertStringContainsString('Administrator rights revoked', $audit);
    }

    public function testOperatorEventAppearsInTheAccessAuditWithoutAnAccountLink(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->assertTrue(self::getContainer()->get(AccountAccessManager::class)->promoteForOperator($target));
        $this->loginClient($this->Client, $admin, 'default');

        $audit = $this->Client->request('GET', '/admin/accounts/' . $target->requireId())->filter('.account-access-events');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Administrator rights granted', $audit->text());
        $this->assertStringContainsString('System', $audit->text());
        $this->assertCount(0, $audit->filter('a'));
    }

    public function testRevokedAdministratorLosesAccessToTheAdministration(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $targetClient = new KernelBrowser(self::$kernel);
        $targetClient->disableReboot();
        $this->loginClient($targetClient, $target, 'default');
        $targetClient->request('GET', '/admin/accounts');
        $this->assertStatusCode(200, $targetClient);

        $this->loginClient($this->Client, $admin, 'default');
        $details = $this->Client->request('GET', '/admin/accounts/' . $target->getId());
        $this->Client->submit($details->filter('form[action$="/demote"] button')->form());
        $this->assertStatusCode(303, $this->Client);

        $targetClient->request('GET', '/admin/accounts');

        $this->isSuccessful($targetClient->getResponse(), false);
    }

    public function testRoleFormsAreOnlyShownForOtherActivatedAccounts(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $own = $this->Client->request('GET', '/admin/accounts/' . $admin->getId());
        $this->assertCount(0, $own->filter('form[action$="/promote"], form[action$="/demote"]'));

        $this->getEmptyAccount()->setSuspended(true);
        $this->getEntityManager()->flush();
        $suspended = $this->Client->request('GET', '/admin/accounts/' . $target->getId());
        $this->assertCount(0, $suspended->filter('form[action$="/promote"], form[action$="/demote"]'));

        $this->getEmptyAccount()->setSuspended(false)->setActivationHash('pending');
        $this->getEntityManager()->flush();
        $pending = $this->Client->request('GET', '/admin/accounts/' . $target->getId());
        $this->assertCount(0, $pending->filter('form[action$="/promote"], form[action$="/demote"]'));
    }

    public function testRoleChangeRequiresCsrfToken(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $this->Client->request('POST', '/admin/accounts/' . $target->getId() . '/promote');

        $this->assertStatusCode(403, $this->Client);
        $this->assertSame(UserRole::User, $this->reloadAccount($target)->getRole());
    }

    public function testAccessManagerRejectsInvalidRoleChanges(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $regular = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $manager = self::getContainer()->get(AccountAccessManager::class);

        $this->assertFalse($manager->demote($admin, $admin), 'own rights');
        $this->assertFalse($manager->demote($regular, $admin), 'no administrator');
        $this->assertFalse($manager->promote($admin, $regular), 'actor is no administrator');

        $regular->setSuspended(true);
        $this->getEntityManager()->flush();
        $this->assertFalse($manager->promote($regular, $admin), 'suspended');

        $regular->setSuspended(false)->setActivationHash('pending');
        $this->getEntityManager()->flush();
        $this->assertFalse($manager->promote($regular, $admin), 'pending activation');

        $regular->setActivationHash(null);
        $this->getEntityManager()->flush();
        $this->assertTrue($manager->promote($regular, $admin));
        $this->assertFalse($manager->promote($regular, $admin), 'already administrator');

        $this->assertTrue($manager->demote($admin, $regular), 'the new administrator may revoke the rights of the other one');
        $this->assertFalse($manager->demote($regular, $admin), 'the former administrator can no longer act');
        $this->assertSame(UserRole::Admin, $this->reloadAccount($regular)->getRole());
    }

    private function apiTokenManager(): ApiTokenManager
    {
        return self::getContainer()->get(ApiTokenManager::class);
    }

    /**
     * @return list<array{action: string, actorId: int, actorName: ?string, createdAt: int}>
     */
    private function accessEventsFor(int $accountId): array
    {
        $this->getEntityManager()->clear();

        return self::getContainer()->get(AccountAccessEventRepository::class)->findLatestForAccount($accountId);
    }

    public function testPagesAreMarkedOnlyWhileImpersonating(): void
    {
        $administrator = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount()->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $administrator, 'default');

        $dashboard = $this->Client->request('GET', '/dashboard');
        $this->assertCount(0, $dashboard->filter('.impersonation-bar, .impersonation-frame'));

        $this->switchUser($this->Client, $target->getUsername());

        foreach (['/dashboard', '/settings/general', '/dashboard/help'] as $url) {
            $page = $this->Client->request('GET', $url);

            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(1, $page->filter('.impersonation-frame'), $url);
            $this->assertStringContainsString($target->getUsername(), $page->filter('.impersonation-bar')->text());
        }

        $fragment = $this->Client->xmlHttpRequest('GET', '/settings/general');
        $this->assertCount(0, $fragment->filter('.impersonation-bar, .impersonation-frame'));

        $this->exitImpersonation($this->Client);
        $dashboard = $this->Client->followRedirect();
        $this->assertCount(0, $dashboard->filter('.impersonation-bar, .impersonation-frame'));
    }

    public function testAdministratorNeedsConsentToSwitchFromAccountDetails(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount()->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
        $detailsPath = '/admin/accounts/' . $target->getId();

        $details = $this->Client->request('GET', $detailsPath);
        $form = $details->filter('form[action="/switch-user"] button')->form();
        $this->getEmptyAccount()->setAllowSupport(false);
        $this->getEntityManager()->flush();

        $this->Client->submit($form);
        $this->assertStatusCode(403, $this->Client);
        $details = $this->Client->request('GET', $detailsPath);
        $this->assertCount(0, $details->filter('form[action="/switch-user"]'));
    }

    public function testAdministratorCannotSwitchToSuspendedOrAdministratorAccounts(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount()->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
        $detailsPath = '/admin/accounts/' . $target->getId();

        $form = $this->Client->request('GET', $detailsPath)->filter('form[action="/switch-user"] button')->form();
        $this->getEmptyAccount()->setSuspended(true);
        $this->getEntityManager()->flush();

        $this->assertCount(0, $this->Client->request('GET', $detailsPath)->filter('form[action="/switch-user"]'));
        $this->Client->submit($form);
        $this->assertStatusCode(403, $this->Client);

        $this->getEmptyAccount()->setSuspended(false)->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();

        $this->assertCount(0, $this->Client->request('GET', $detailsPath)->filter('form[action="/switch-user"]'));
        $this->Client->submit($form);
        $this->assertStatusCode(403, $this->Client);
        $this->assertSame(
            $admin->getUsername(),
            self::getContainer()->get(TokenStorageInterface::class)->getToken()?->getUserIdentifier()
        );
    }

    public function testAdministratorCanSuspendAndRestoreRegularAccountWithAuditTrail(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
        $detailsPath = '/admin/accounts/' . $target->getId();

        $details = $this->Client->request('GET', $detailsPath);
        $this->assertSame('Active', trim($details->filter('dl dd')->eq(2)->text()));
        $this->Client->submit($details->filter('form[action$="/suspend"] button')->form());
        $this->assertStatusCode(303, $this->Client);

        $target = $this->reloadAccount($target);
        $this->assertTrue($target->isSuspended());
        $this->assertSame(1, $target->getAuthenticationVersion());

        $details = $this->Client->request('GET', $detailsPath);
        $this->assertSame('Suspended', trim($details->filter('dl dd')->eq(2)->text()));
        $this->assertCount(1, $details->filter('form[action$="/restore"]'));
        $this->assertStringContainsString('Suspended', $details->filter('.account-access-events')->text());
        $actor = $details->filter('.account-access-events tbody tr td')->eq(1)->filter('a');
        $this->assertSame($admin->getUsername(), $actor->text());
        $this->assertSame('/admin/accounts/' . $admin->getId(), $actor->attr('href'));

        $filtered = $this->Client->request('GET', '/admin/accounts', [
            'role' => 'user',
            'status' => 'suspended',
        ]);
        $this->assertStringContainsString($target->getUsername(), $filtered->filter('tbody')->text());
        $this->assertStringNotContainsString($admin->getUsername(), $filtered->filter('tbody')->text());

        $this->Client->submit($details->filter('form[action$="/restore"] button')->form());
        $this->assertStatusCode(303, $this->Client);

        $target = $this->reloadAccount($target);
        $this->assertFalse($target->isSuspended());
        $this->assertSame(2, $target->getAuthenticationVersion());

        $details = $this->Client->request('GET', $detailsPath);
        $this->assertCount(2, $details->filter('.account-access-events tbody tr'));
        $this->assertStringContainsString('Restored', $details->filter('.account-access-events')->text());
    }

    public function testDuplicateSuspensionDoesNotCreateAnotherAuditEvent(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
        $detailsPath = '/admin/accounts/' . $target->getId();

        $details = $this->Client->request('GET', $detailsPath);
        $values = $details->filter('form[action$="/suspend"] button')->form()->getPhpValues();

        $this->Client->request('POST', $detailsPath . '/suspend', $values);
        $this->assertStatusCode(303, $this->Client);
        $this->Client->request('POST', $detailsPath . '/suspend', $values);
        $this->assertStatusCode(303, $this->Client);

        $target = $this->reloadAccount($target);
        $this->assertSame(1, $target->getAuthenticationVersion());
        $details = $this->Client->request('GET', $detailsPath);
        $this->assertCount(1, $details->filter('.account-access-events tbody tr'));
    }

    public function testSuspensionRequiresCsrfToken(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $this->Client->request('POST', '/admin/accounts/' . $target->getId() . '/suspend');

        $this->assertStatusCode(403, $this->Client);
        $target = $this->reloadAccount($target);
        $this->assertFalse($target->isSuspended());
    }

    public function testAdministratorCannotSuspendAnotherAdministrator(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $details = $this->Client->request('GET', '/admin/accounts/' . $target->getId());

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $details->filter('form[action$="/suspend"]'));
    }

    public function testAccessManagerRejectsInvalidTransitions(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $regular = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $manager = self::getContainer()->get(AccountAccessManager::class);
        $unsaved = new Account(1_700_000_000);

        $this->assertFalse($manager->suspend($unsaved, $admin));
        $this->assertFalse($manager->suspend($regular, $unsaved));
        $this->assertFalse($manager->suspend($regular, $regular));
        $this->assertFalse($manager->suspend($admin, $regular));
        $this->assertTrue($manager->suspend($regular, $admin));
        $this->assertFalse($manager->suspend($regular, $admin));
        $this->assertTrue($manager->restore($regular, $admin));
        $this->assertFalse($manager->restore($regular, $admin));

        $regular->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->assertFalse($manager->suspend($regular, $admin));

        $regular->setRole(UserRole::User)->setActivationHash('pending');
        $this->getEntityManager()->flush();
        $this->assertFalse($manager->suspend($regular, $admin));
    }

    public function testSuspensionInvalidatesAnExistingBrowserSession(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $targetClient = new KernelBrowser(self::$kernel);
        $targetClient->disableReboot();
        $this->loginClient($targetClient, $target, 'default');
        $targetClient->request('GET', '/settings/account');
        $this->assertStatusCode(200, $targetClient);

        $this->loginClient($this->Client, $admin, 'default');
        $details = $this->Client->request('GET', '/admin/accounts/' . $target->getId());
        $this->Client->submit($details->filter('form[action$="/suspend"] button')->form());
        $this->assertStatusCode(303, $this->Client);

        $targetClient->request('GET', '/settings/account');

        $this->isSuccessful($targetClient->getResponse(), false);
    }

    public function testAccountWithPendingActivationIsLoggedOutOnTheNextRequest(): void
    {
        $account = $this->getEmptyAccount();
        $this->loginClient($this->Client, $account, 'default');
        $this->Client->request('GET', '/settings/account');
        $this->assertStatusCode(200, $this->Client);

        $this->getEmptyAccount()->setNewActivationHash();
        $this->getEntityManager()->flush();
        $this->Client->request('GET', '/settings/account');

        $this->assertStatusCode(302, $this->Client);
        $this->assertStringEndsWith('/login', (string) $this->Client->getResponse()->headers->get('Location'));
        $this->assertNull(self::getContainer()->get(TokenStorageInterface::class)->getToken());
    }

    public function testAccountWithPendingActivationCannotReturnWithTheRememberMeCookie(): void
    {
        $account = $this->registerUniqueAccount('remembered-password');
        $this->Client->request('GET', '/en/login');
        $this->Client->submitForm('Login', [
            '_username' => $account->getUsername(),
            '_password' => 'remembered-password',
            '_remember_me' => 'on',
        ]);
        $this->Client->getCookieJar()->expire('MOCKSESSID');
        $this->Client->request('GET', '/settings/account');
        $this->assertStatusCode(200, $this->Client);

        $this->findExisting(Account::class, $this->idOf($account))->setNewActivationHash();
        $this->getEntityManager()->flush();
        $this->Client->request('GET', '/settings/account');

        $this->assertStatusCode(302, $this->Client);
        $this->assertStringEndsWith('/login', (string) $this->Client->getResponse()->headers->get('Location'));
    }

    public function testSuspendedAccountIsRejectedByApiAuthentication(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $passwordHasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $target->setPassword($passwordHasher->hashPassword($target, 'emptyPassword'));
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $details = $this->Client->request('GET', '/admin/accounts/' . $target->getId());
        $this->Client->submit($details->filter('form[action$="/suspend"] button')->form());
        $this->assertStatusCode(303, $this->Client);

        $apiClient = $this->makeClient([
            'PHP_AUTH_USER' => 'empty',
            'PHP_AUTH_PW' => 'emptyPassword',
        ]);
        $apiClient->request('POST', '/api/import/activity');

        $this->assertStatusCode(401, $apiClient);
    }

    public function testImpersonatingAdministratorCannotOpenAdministration(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount()->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $this->switchUser($this->Client, $target->getUsername());
        $this->assertStatusCode(302, $this->Client);
        $this->Client->request('GET', '/admin/accounts');

        $this->assertStatusCode(403, $this->Client);

        $this->Client->request('GET', '/admin/system');
        $this->assertStatusCode(403, $this->Client);

        $this->Client->request('GET', '/update');
        $this->assertStatusCode(403, $this->Client);

        $this->Client->request('POST', '/update/start');
        $this->assertStatusCode(403, $this->Client);
    }

    public function testActivationMailIsSentAgainInTheLanguageOfTheAccount(): void
    {
        $hash = str_repeat('a1', 16);
        $target = $this->getEmptyAccount()->setActivationHash($hash)->setLanguage('de');

        $this->resendActivationMail($target);

        $this->assertEmailCount(1);
        $mail = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $mail);
        $this->assertEmailAddressContains($mail, 'To', $target->getMail());
        $this->assertEmailHtmlBodyContains($mail, 'Bitte aktiviere');
        $this->assertEmailHtmlBodyContains($mail, 'http://localhost/de/account/activate/' . $hash);

        $details = $this->Client->followRedirect();
        $this->assertStringContainsString('The activation mail has been sent.', $details->filter('.flash-messages .d-alert-success')->text());
        $this->assertStringContainsString('Activation mail resent', $details->filter('.account-access-events tbody tr')->text());
        $this->assertSame($hash, $this->reloadAccount($target)->getActivationHash());

        $this->Client->request('GET', '/de/account/activate/' . $hash);
        $this->assertStatusCode(200, $this->Client);
        $this->assertTrue($this->reloadAccount($target)->isActivated());
    }

    #[WithEnvironmentVariable('MAILER_DSN', 'smtp://127.0.0.1:1')]
    public function testActivationMailReportsUnreachableMailServer(): void
    {
        $this->assertActivationMailFails('Connection could not be established');
    }

    #[WithEnvironmentVariable('MAIL_SENDER', 'invalid')]
    public function testActivationMailReportsInvalidSenderAddress(): void
    {
        $this->assertActivationMailFails('Email "invalid"');
    }

    private function assertActivationMailFails(string $error): void
    {
        $this->resendActivationMail($this->getEmptyAccount()->setActivationHash(str_repeat('a1', 16)));

        $details = $this->Client->followRedirect();
        $this->assertStringContainsString('The activation mail could not be sent: ' . $error, $details->filter('.flash-messages .d-alert-error')->text());
        $this->assertCount(0, $details->filter('.account-access-events'));
    }

    public function testActivationMailIsOnlyAvailableForPendingAccounts(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount()->setActivationHash(str_repeat('a1', 16));
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
        $path = '/admin/accounts/' . $target->getId();
        $form = $this->Client->request('GET', $path)->filter('form[action$="/activation-mail"] button')->form();

        $this->getEmptyAccount()->setSuspended(true);
        $this->getEntityManager()->flush();
        $this->assertCount(0, $this->Client->request('GET', $path)->filter('form[action$="/activation-mail"]'));
        $this->Client->submit($form);
        $this->assertEmailCount(0);
        $this->assertStringContainsString(
            'The account cannot be activated by mail.',
            $this->Client->followRedirect()->filter('.flash-messages .d-alert-error')->text()
        );

        $this->getEmptyAccount()->setSuspended(false)->setActivationHash(null);
        $this->getEntityManager()->flush();
        $this->assertCount(0, $this->Client->request('GET', $path)->filter('form[action$="/activation-mail"]'));
        $this->Client->submit($form);
        $this->assertStatusCode(404, $this->Client);
    }

    public function testActivationMailRequiresCsrfToken(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount()->setActivationHash(str_repeat('a1', 16));
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $this->Client->request('POST', '/admin/accounts/' . $target->getId() . '/activation-mail');

        $this->assertStatusCode(403, $this->Client);
        $this->assertEmailCount(0);
    }

    private function resendActivationMail(Account $target): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $details = $this->Client->request('GET', '/admin/accounts/' . $target->getId());
        $this->Client->submit($details->filter('form[action$="/activation-mail"] button')->form());
        $this->assertStatusCode(303, $this->Client);
    }

    public function testAccountIsDeletedWithItsDataAndFiles(): void
    {
        $target = $this->getEmptyAccount();
        $id = $this->idOf($target);
        $dataDirectory = sys_get_temp_dir() . '/account-deletion-' . bin2hex(random_bytes(8));
        new Filesystem()->dumpFile($dataDirectory . '/poster/' . $id . '-poster.png', '');
        self::getContainer()->set(AccountFiles::class, new AccountFiles($dataDirectory, new Filesystem()));

        try {
            $this->submitDeletion($target, $target->getUsername());

            $this->assertSame('/admin/accounts', $this->Client->getResponse()->headers->get('Location'));
            $this->assertFileDoesNotExist($dataDirectory . '/poster/' . $id . '-poster.png');
        } finally {
            new Filesystem()->remove($dataDirectory);
        }

        $this->assertStringContainsString('The account empty has been deleted.', $this->Client->followRedirect()->filter('.flash-messages .d-alert-success')->text());
        $this->getEntityManager()->clear();
        $this->assertNull($this->getEntityManager()->find(Account::class, $id));
        $this->Client->request('GET', '/admin/accounts/' . $id);
        $this->assertStatusCode(404, $this->Client);

        $deletion = $this->Client->request('GET', '/admin')->filter('.account-deletions tbody tr')->text();
        $this->assertStringContainsString('#' . $id, $deletion);
        $this->assertStringContainsString('default', $deletion);
    }

    public function testFilesThatCannotBeRemovedAreReported(): void
    {
        $target = $this->getEmptyAccount();
        $id = $this->idOf($target);
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('remove')->willThrowException(new IOException('/secret/path'));
        self::getContainer()->set(AccountFiles::class, new AccountFiles('/not-existing', $filesystem));

        $this->submitDeletion($target, $target->getUsername());

        $warning = $this->Client->followRedirect()->filter('.flash-messages .d-alert-warning')->text();
        $this->assertStringContainsString('but not all of its files', $warning);
        $this->assertStringContainsString('"' . $id . '-"', $warning);
        $this->assertStringNotContainsString('/secret/path', $warning);
        $this->getEntityManager()->clear();
        $this->assertNull($this->getEntityManager()->find(Account::class, $id));
    }

    public function testDeletionRequiresTheMatchingUsername(): void
    {
        $target = $this->getEmptyAccount();

        $this->submitDeletion($target, 'default');

        $this->assertStringContainsString('The username does not match.', $this->Client->followRedirect()->filter('.flash-messages .d-alert-error')->text());
        $this->assertSame('empty', $this->reloadAccount($target)->getUsername());
    }

    public function testDeletionRequiresCsrfToken(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $this->Client->request('POST', '/admin/accounts/' . $target->getId() . '/delete', [
            'form' => [
                'username' => $target->getUsername(),
            ],
        ]);

        $this->assertStatusCode(403, $this->Client);
        $this->assertSame('empty', $this->reloadAccount($target)->getUsername());
    }

    public function testAdministratorsCannotBeDeleted(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $target = $this->getEmptyAccount();
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
        $path = '/admin/accounts/' . $target->getId();
        $form = $this->Client->request('GET', $path)->filter('form[action$="/delete"] button')->form([
            'form[username]' => $target->getUsername(),
        ]);

        $this->getEmptyAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();

        $this->assertCount(0, $this->Client->request('GET', $path)->filter('form[action$="/delete"]'));
        $this->assertCount(0, $this->Client->request('GET', '/admin/accounts/' . $admin->getId())->filter('form[action$="/delete"]'));
        $this->Client->submit($form);
        $this->assertStatusCode(404, $this->Client);

        $manager = self::getContainer()->get(AccountAccessManager::class);
        $this->assertFalse($manager->delete($this->getEmptyAccount(), $this->getDefaultAccount()), 'administrator');
        $this->assertFalse($manager->delete($this->getDefaultAccount(), $this->getDefaultAccount()), 'own account');
        $this->assertSame('empty', $this->reloadAccount($target)->getUsername());
    }

    #[TestWith([true, null])]
    #[TestWith([false, 'a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1'])]
    public function testSuspendedAndPendingAccountsCanBeDeleted(bool $suspended, ?string $activationHash): void
    {
        $target = $this->getEmptyAccount()->setSuspended($suspended)->setActivationHash($activationHash);
        $id = $this->idOf($target);

        $this->submitDeletion($target, $target->getUsername());

        $this->assertSame('/admin/accounts', $this->Client->getResponse()->headers->get('Location'));
        $this->getEntityManager()->clear();
        $this->assertNull($this->getEntityManager()->find(Account::class, $id));
    }

    private function submitDeletion(Account $target, string $username): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');

        $details = $this->Client->request('GET', '/admin/accounts/' . $target->getId());
        $this->assertCount(1, $details->filter('form[action$="/delete"] label[for="form_username"]'));
        $this->Client->submit($details->filter('form[action$="/delete"] button')->form([
            'form[username]' => $username,
        ]));
        $this->assertStatusCode(303, $this->Client);
    }

    private function reloadAccount(Account $account): Account
    {
        $reloaded = $this->getEntityManager()->find(Account::class, $account->getId());
        $this->assertInstanceOf(Account::class, $reloaded);

        return $reloaded;
    }
}
