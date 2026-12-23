<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Bundle\CoreBundle\Tests\Security\TwoFactor\EnablesTwoFactorTrait;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

#[Group('requiresKernel')]
#[Group('requiresClient')]
#[Group('requiresDoctrine')]
final class TwoFactorLoginTest extends AbstractFixturesAwareWebTestCase
{
    use EnablesTwoFactorTrait;

    private const string PASSWORD = 'two-factor-test-password';

    private const int MAX_ATTEMPTS = 5;

    private Account $account;

    /**
     * @var list<string>
     */
    private array $recoveryCodes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->registerUniqueAccount(self::PASSWORD);
        $this->recoveryCodes = $this->enableTwoFactor($this->account);
        $this->Client->setServerParameter('REMOTE_ADDR', '10.' . implode('.', [random_int(0, 255), random_int(0, 255), random_int(1, 254)]));
    }

    public function testPasswordAloneDoesNotGiveAccess(): void
    {
        $this->submitPassword();

        foreach (['/dashboard', '/settings/account', '/settings/two-factor', '/en/login', '/athlete/' . $this->account->getUsername()] as $path) {
            $this->Client->request('GET', $path);

            $this->assertStatusCode(302, $this->Client);
            $this->assertStringEndsWith('/2fa', (string) $this->Client->getResponse()->headers->get('Location'), $path);
        }
    }

    public function testPasswordAndCodeGiveAccessToTheRequestedPage(): void
    {
        $this->Client->request('GET', '/settings/account');
        $this->submitPassword($this->Client->followRedirect());
        $this->Client->followRedirect();
        $this->assertStringEndsWith('/2fa', (string) $this->Client->getResponse()->headers->get('Location'));
        $this->submitCode($this->currentCode());

        $this->assertStringEndsWith('/settings/account', (string) $this->Client->getResponse()->headers->get('Location'));
        $this->Client->followRedirect();
        $this->assertStatusCode(200, $this->Client);
    }

    public function testRecoveryCodeGivesAccessOnce(): void
    {
        $this->submitPassword();
        $this->submitCode($this->recoveryCodes[0]);
        $this->assertDashboardIsAccessible(true);

        $this->Client->request('GET', '/logout');
        $this->submitPassword();
        $this->submitCode($this->recoveryCodes[0]);

        $this->assertDashboardIsAccessible(false);
    }

    public function testWrongCodeIsReported(): void
    {
        $this->submitPassword();
        $this->submitCode('000000');
        $page = $this->Client->followRedirect();

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('This code is not valid or has already been used.', trim($page->filter('p.error')->text()));
        $this->assertDashboardIsAccessible(false);
    }

    public function testCodeWithoutCsrfTokenIsRejected(): void
    {
        $this->submitPassword();
        $this->Client->request('POST', '/2fa_check', [
            '_auth_code' => $this->currentCode(),
        ]);

        $this->assertDashboardIsAccessible(false);
    }

    public function testCodesAreThrottledEvenIfThePasswordIsEnteredAgain(): void
    {
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; ++$attempt) {
            $this->submitPassword();
            $this->submitCode('000000');
            $this->Client->request('GET', '/logout');
        }

        $this->submitPassword();
        $this->submitCode($this->currentCode());

        $this->assertDashboardIsAccessible(false);
    }

    public function testLoginCanBeCancelled(): void
    {
        $this->submitPassword();
        $this->Client->request('GET', '/2fa');
        $this->Client->clickLink('Cancel login');

        $this->Client->request('GET', '/en/login');
        $this->assertStatusCode(200, $this->Client);
    }

    public function testRememberMeCookieIsOnlySetAfterTheCode(): void
    {
        $this->submitPassword(rememberMe: true);
        $this->assertNull($this->Client->getCookieJar()->get('REMEMBERME'));

        $this->submitCode($this->currentCode());
        $this->assertInstanceOf(Cookie::class, $this->Client->getCookieJar()->get('REMEMBERME'));

        $this->Client->getCookieJar()
            ->expire('PHPSESSID');
        $this->Client->getCookieJar()
            ->expire('MOCKSESSID');
        $this->assertDashboardIsAccessible(true);
    }

    public function testXhrIsSentToTheLoginPage(): void
    {
        $this->submitPassword();
        $this->Client->followRedirects();
        $this->Client->xmlHttpRequest('GET', '/dashboard');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringEndsWith('/login', (string) $this->Client->getResponse()->headers->get('X-Runalyze-Login-Url'));
        $this->assertCount(0, $this->Client->getCrawler()->filter('input[name="_auth_code"]'));
    }

    public function testBasicAuthenticationAlsoRequiresTheCode(): void
    {
        $this->Client->request('GET', '/dashboard', server: $this->basicCredentials());

        $this->assertStatusCode(302, $this->Client);
        $this->assertStringEndsWith('/2fa', (string) $this->Client->getResponse()->headers->get('Location'));
    }

    #[TestWith([true, 401])]
    #[TestWith([false, 200])]
    public function testApiRejectsThePasswordOnlyWithTwoFactorAuthentication(bool $enabled, int $expectedStatusCode): void
    {
        if (! $enabled) {
            $this->twoFactorManager()
                ->disable($this->account);
        }

        $this->Client->request('POST', '/api/import/activity', server: $this->basicCredentials());

        $this->assertStatusCode($expectedStatusCode, $this->Client);
    }

    private function submitPassword(?Crawler $loginPage = null, bool $rememberMe = false): void
    {
        $form = ($loginPage ?? $this->Client->request('GET', '/en/login'))
            ->filter('form')
            ->form([
                '_username' => $this->account->getUsername(),
                '_password' => self::PASSWORD,
            ]);
        $rememberMeField = $form['_remember_me'];
        $this->assertInstanceOf(ChoiceFormField::class, $rememberMeField);
        $rememberMe ? $rememberMeField->tick() : $rememberMeField->untick();

        $this->Client->submit($form);
        $this->assertStatusCode(302, $this->Client);
    }

    private function submitCode(string $code): void
    {
        $this->Client->request('GET', '/2fa');
        $this->assertStatusCode(200, $this->Client);
        $this->Client->submitForm('Confirm', [
            '_auth_code' => $code,
        ]);
        $this->assertStatusCode(302, $this->Client);
    }

    private function assertDashboardIsAccessible(bool $accessible): void
    {
        $this->Client->request('GET', '/dashboard');

        $this->assertStatusCode($accessible ? 200 : 302, $this->Client);
    }

    /**
     * @return array<string, string>
     */
    private function basicCredentials(): array
    {
        return [
            'PHP_AUTH_USER' => $this->account->getUsername(),
            'PHP_AUTH_PW' => self::PASSWORD,
        ];
    }
}
