<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\Settings;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Bundle\CoreBundle\Tests\Security\TwoFactor\EnablesTwoFactorTrait;
use Symfony\Component\DomCrawler\Crawler;

#[Group('requiresKernel')]
#[Group('requiresClient')]
#[Group('requiresDoctrine')]
final class TwoFactorControllerTest extends AbstractFixturesAwareWebTestCase
{
    use EnablesTwoFactorTrait;

    private const string PATH = '/settings/two-factor';

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->getDefaultAccount();
    }

    public function testAccountSettingsLinkToTheTwoFactorSettings(): void
    {
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/settings/account');

        $this->assertCount(1, $page->filter('a[href="' . self::PATH . '"]'));
    }

    public function testUserCanEnableTwoFactorAuthentication(): void
    {
        $this->loginClient($this->Client, $this->account, 'default');
        $page = $this->Client->request('GET', self::PATH);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('no-store', (string) $this->Client->getResponse()->headers->get('Cache-Control'));
        $this->assertStringStartsWith('data:image/svg+xml;base64,', (string) $page->filter('.panel-content img')->attr('src'));

        $page = $this->submitEnrolment($this->currentCode($this->displayedSecret($page)));

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(10, $page->filter('#recovery-codes li'));
        $this->assertTrue($this->twoFactorManager()->isEnabledFor($this->account));

        $page = $this->Client->request('GET', self::PATH);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('#recovery-codes, #two-factor-secret'));
        $this->assertStringContainsString('Unused recovery codes: 10', $page->text());
    }

    public function testWrongCodeKeepsTheDisplayedSecret(): void
    {
        $this->loginClient($this->Client, $this->account, 'default');
        $secret = $this->displayedSecret($this->Client->request('GET', self::PATH));

        $page = $this->submitEnrolment('000000');

        $this->assertStatusCode(422, $this->Client);
        $this->assertStringContainsString('This code is not valid. Please try the current one.', $page->text());
        $this->assertSame($secret, $this->displayedSecret($page));
        $this->assertFalse($this->twoFactorManager()->isEnabledFor($this->account));
    }

    public function testEnablingEndsOtherSessionsButNotTheCurrentOne(): void
    {
        $this->loginClient($this->Client, $this->account, 'default');
        $this->Client->request('GET', '/dashboard');
        $otherSession = $this->Client->getCookieJar()
            ->all();

        $this->Client->getCookieJar()
            ->clear();
        $this->loginClient($this->Client, $this->account, 'default');
        $page = $this->Client->request('GET', self::PATH);
        $this->submitEnrolment($this->currentCode($this->displayedSecret($page)));

        $this->Client->request('GET', '/dashboard');
        $this->assertStatusCode(200, $this->Client);

        $this->Client->getCookieJar()
            ->clear();
        foreach ($otherSession as $cookie) {
            $this->Client->getCookieJar()
                ->set($cookie);
        }

        $this->Client->request('GET', '/dashboard');
        $this->assertStatusCode(302, $this->Client);
    }

    public function testUserCanReplaceRecoveryCodes(): void
    {
        $oldCodes = $this->enableTwoFactor($this->account);
        $this->loginClient($this->Client, $this->account, 'default');
        $this->Client->request('GET', self::PATH);

        $page = $this->Client->submitForm('Create new recovery codes');

        $newCodes = $page->filter('#recovery-codes li')
            ->each(static fn (Crawler $code): string => $code->text());
        $this->assertCount(10, $newCodes);
        $this->assertSame([], array_intersect($oldCodes, $newCodes));
        $this->assertTrue($this->twoFactorManager()->verify($this->account, $newCodes[0]));
    }

    public function testUserCanDisableTwoFactorAuthentication(): void
    {
        $this->enableTwoFactor($this->account);
        $this->loginClient($this->Client, $this->account, 'default');
        $this->Client->request('GET', self::PATH);

        $this->Client->submitForm('Disable two-factor authentication');
        $this->assertStatusCode(302, $this->Client);
        $page = $this->Client->followRedirect();

        $this->assertStringContainsString('Two-factor authentication has been disabled.', $page->filter('.flash-messages')->text());
        $this->assertFalse($this->twoFactorManager()->isEnabledFor($this->account));
    }

    #[TestWith([self::PATH . '/disable'])]
    #[TestWith([self::PATH . '/recovery-codes'])]
    public function testChangesRequireACsrfToken(string $path): void
    {
        $recoveryCodes = $this->enableTwoFactor($this->account);
        $this->loginClient($this->Client, $this->account, 'default');

        $this->Client->request('POST', $path, [
            '_token' => 'invalid',
        ]);

        $this->assertStatusCode(403, $this->Client);
        $this->assertTrue($this->twoFactorManager()->verify($this->account, $recoveryCodes[0]));
    }

    #[TestWith(['GET', self::PATH])]
    #[TestWith(['POST', self::PATH . '/disable'])]
    #[TestWith(['POST', self::PATH . '/recovery-codes'])]
    public function testOlderLoginMustBeConfirmed(string $method, string $path): void
    {
        $this->loginClient($this->Client, $this->account, 'default', time() - 31 * 60);

        $this->Client->request($method, $path);
        $this->assertStatusCode(302, $this->Client);
        $page = $this->Client->followRedirect();

        $this->assertCount(1, $page->filter('input[name="_username"][readonly]'));
    }

    public function testAdministratorCannotManageTheSecondFactorOfAnotherAccount(): void
    {
        $administrator = $this->getEmptyAccount()
            ->setRole(UserRole::Admin);
        $this->account->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $administrator, 'default');
        $this->switchUser($this->Client, $this->account->getUsername());

        $page = $this->Client->request('GET', '/settings/account');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('a[href="' . self::PATH . '"]'));

        $this->Client->request('GET', self::PATH);
        $this->assertStatusCode(403, $this->Client);
    }

    private function submitEnrolment(string $code): Crawler
    {
        return $this->Client->submitForm('Enable two-factor authentication', [
            'enable_two_factor[code]' => $code,
        ]);
    }

    /**
     * @return non-empty-string
     */
    private function displayedSecret(Crawler $page): string
    {
        $secret = str_replace(' ', '', $page->filter('#two-factor-secret')->text());
        $this->assertNotSame('', $secret);

        return $secret;
    }
}
