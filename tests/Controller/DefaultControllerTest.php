<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Account\TimezoneIds;
use App\Component\Account\UserRole;
use App\Component\Legal\LegalDocument;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Conf;
use App\Entity\Equipment;
use App\Entity\EquipmentType;
use App\Entity\Plugin as PluginEntity;
use App\Entity\PluginConf;
use App\Entity\Raceresult;
use App\Entity\Sport;
use App\Entity\Training;
use App\Entity\User;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Configuration\ConfigurationUpdater;
use App\Services\LegalDocumentStore;
use App\Services\PluginInstallationManager;
use App\Services\UnsubscribeHashGenerator;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Mime\Email;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class DefaultControllerTest extends AbstractFixturesAwareWebTestCase
{
    private const string KNOWN_PASSWORD = 'irrelevant-for-this-test';

    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        self::getContainer()->get('app.cache.registration')->clear();
        $this->Account = $this->registerUniqueAccount(self::KNOWN_PASSWORD);
    }

    private function createHashGenerator(): UnsubscribeHashGenerator
    {
        return self::getContainer()->get(UnsubscribeHashGenerator::class);
    }

    private function allowSupportFor(Account $account): void
    {
        $account->setAllowSupport(true);

        $this->getEntityManager()
            ->persist($account);
        $this->getEntityManager()
            ->flush();
    }

    public function testIndexActionRedirectsToLoginWhenNotAuthenticated(): void
    {
        $this->Client->request('GET', '/');

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/en/login', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testAnonymousIndexAndLoginWork(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/');

        $this->assertStatusCode(302, $client);
        $this->assertSame('/en/login', $client->getResponse()->headers->get('Location'));

        $crawler = $client->followRedirect();

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $crawler->filter('form input[name="_username"]'));
    }

    public function testIndexActionRedirectsToDashboardWhenAuthenticated(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/');

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/dashboard', $this->Client->getResponse()->headers->get('Location'));
    }

    private function assertApplicationAssets(Crawler $page, ?string $entry = null, string $basePath = ''): void
    {
        $stylesheet = 'link[rel="stylesheet"][href^="' . $basePath . '/build/application-"][href$=".css"]';

        $this->assertCount(1, $page->filter($stylesheet));
        $this->assertCount(0, $page->filter('link[href*="runalyze-style.css"]'));
        $this->assertCount(0, $page->filter('link[href*="/build/installer-"]'));
        $this->assertCount(0, $page->filter('script[src*="scripts.min.js"]'));
        $this->assertCount(0, $page->filter('script[src*="/build/app-"], script[src*="/build/runtime-foundation-"]'));
        if ($entry === null) {
            $this->assertCount(0, $page->filter('script[type="module"][src], link[rel="modulepreload"]'));

            return;
        }

        $moduleScript = 'script[type="module"][src^="' . $basePath . '/build/' . $entry . '-"][src$=".js"]';
        $this->assertCount(1, $page->filter($moduleScript));

        $assets = $page->filter($stylesheet . ', ' . $moduleScript);
        $this->assertCount(2, $assets);
        $this->assertSame('link', $assets->eq(0)->nodeName());
        $this->assertSame('module', $assets->eq(1)->attr('type'));
        $this->assertCount(1, $page->filter('script[type="module"][src]'));
    }

    public function testLoginActionRendersTheLoginFormWhenNotAuthenticated(): void
    {
        $crawler = $this->Client->request('GET', '/en/login');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $crawler->filter('[data-runalyze-bootstrap]'));
        $this->assertCount(0, $crawler->filter('[data-runalyze-request-progress]'));
        $this->assertApplicationAssets($crawler);
        $this->assertStringNotContainsString('Runalyze.init(', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('document.addEventListener("touchstart"', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('__runalyzeQueueFlush', (string) $this->Client->getResponse()->getContent());
        $this->assertFalse($this->Client->getResponse()->headers->has('X-Runalyze-Login-Url'));
    }

    #[TestWith(['en'])]
    #[TestWith(['de'])]
    public function testPagesDeclareTheirLanguage(string $locale): void
    {
        $page = $this->Client->request('GET', '/' . $locale . '/login');

        $this->assertSame($locale, $page->attr('lang'));
        $this->assertCount(1, $page->filter('img[alt="Runalyze Next"]'));
    }

    public function testLoginActionUsesApplicationAssetsBelowWebRoot(): void
    {
        $page = $this->Client->request('GET', '/runalyze/en/login', server: [
            'SCRIPT_NAME' => '/runalyze/index.php',
            'SCRIPT_FILENAME' => '/var/www/public/index.php',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertApplicationAssets($page, basePath: '/runalyze');
    }

    public function testLoginActionRedirectsToDashboardWhenAlreadyAuthenticated(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/en/login');

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/dashboard', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testLoginActionRendersTheAjaxTemplateForAnXmlHttpRequest(): void
    {
        $page = $this->Client->xmlHttpRequest('GET', '/en/login');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('/en/login', $this->Client->getResponse()->headers->get('X-Runalyze-Login-Url'));
        $this->assertCount(1, $page->filter('[role="alert"] a[href="/en/login"]'));
        $this->assertCount(0, $page->filter('script'));
        $this->assertCount(0, $page->filter('link[rel="stylesheet"]'));
        $this->assertTrue($this->Client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    public function testAjaxLoginRedirectPreservesLocaleAndBasePath(): void
    {
        $page = $this->Client->request('GET', '/runalyze/de/login', server: [
            'SCRIPT_NAME' => '/runalyze/index.php',
            'SCRIPT_FILENAME' => '/var/www/public/index.php',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('/runalyze/de/login', $this->Client->getResponse()->headers->get('X-Runalyze-Login-Url'));
        $this->assertCount(1, $page->filter('[role="alert"] a[href="/runalyze/de/login"]'));
    }

    public function testUnauthenticatedAjaxDashboardRedirectsToLoginResponse(): void
    {
        $this->Client->xmlHttpRequest('GET', '/dashboard');
        $this->assertStatusCode(302, $this->Client);
        $this->Client->followRedirect();

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('/en/login', $this->Client->getResponse()->headers->get('X-Runalyze-Login-Url'));
    }

    public function testLoginCheckWithValidCredentialsLogsInAndRedirectsToDashboard(): void
    {
        $crawler = $this->Client->request('GET', '/en/login');
        $form = $crawler->filter('form')
            ->form([
                '_username' => $this->Account->getUsername(),
                '_password' => self::KNOWN_PASSWORD,
            ]);

        $this->Client->submit($form);

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('http://localhost/', $this->Client->getResponse()->headers->get('Location'));

        $this->Client->followRedirect();

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/dashboard', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testLoginCheckWithWrongPasswordRedirectsBackToLoginWithError(): void
    {
        $crawler = $this->Client->request('GET', '/en/login');
        $form = $crawler->filter('form')
            ->form([
                '_username' => $this->Account->getUsername(),
                '_password' => 'this-is-not-the-correct-password',
            ]);

        $this->Client->submit($form);

        $this->assertStatusCode(302, $this->Client);

        $this->Client->followRedirect();

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('class="error"', (string) $this->Client->getResponse()->getContent());
    }

    public function testLoginCheckWithUnknownUsernameRedirectsBackToLoginWithError(): void
    {
        $crawler = $this->Client->request('GET', '/en/login');
        $form = $crawler->filter('form')
            ->form([
                '_username' => 'this-user-does-not-exist',
                '_password' => self::KNOWN_PASSWORD,
            ]);

        $this->Client->submit($form);

        $this->assertStatusCode(302, $this->Client);

        $this->Client->followRedirect();

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('class="error"', (string) $this->Client->getResponse()->getContent());
    }

    public function testLoginCheckWithDisabledAccountRedirectsBackToLoginWithError(): void
    {
        $disabledAccount = $this->registerUniqueAccount(self::KNOWN_PASSWORD, requiresActivation: true);

        $crawler = $this->Client->request('GET', '/en/login');
        $form = $crawler->filter('form')
            ->form([
                '_username' => $disabledAccount->getUsername(),
                '_password' => self::KNOWN_PASSWORD,
            ]);

        $this->Client->submit($form);

        $this->assertStatusCode(302, $this->Client);

        $this->Client->followRedirect();

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('class="error"', (string) $this->Client->getResponse()->getContent());
    }

    public function testLoginCheckWithoutCsrfTokenIsRejected(): void
    {
        $this->Client->request('POST', '/en/login_check', [
            '_username' => $this->Account->getUsername(),
            '_password' => self::KNOWN_PASSWORD,
        ]);

        $this->assertStatusCode(302, $this->Client);

        $this->Client->followRedirect();

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('class="error"', (string) $this->Client->getResponse()->getContent());
    }

    public function testLoginCheckWithInvalidCsrfTokenIsRejected(): void
    {
        $this->Client->request('POST', '/en/login_check', [
            '_username' => $this->Account->getUsername(),
            '_password' => self::KNOWN_PASSWORD,
            '_csrf_token' => 'not-a-valid-csrf-token',
        ]);

        $this->assertStatusCode(302, $this->Client);

        $this->Client->followRedirect();

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('class="error"', (string) $this->Client->getResponse()->getContent());
    }

    public function testSuccessfulLoginWithRememberMeSetsAnAdditionalCookie(): void
    {
        $crawler = $this->Client->request('GET', '/en/login');
        $form = $crawler->filter('form')
            ->form([
                '_username' => $this->Account->getUsername(),
                '_password' => self::KNOWN_PASSWORD,
            ]);

        $this->Client->submit($form);

        $this->assertStatusCode(302, $this->Client);

        $cookieNames = array_map(
            static fn (\Symfony\Component\BrowserKit\Cookie $cookie): string => $cookie->getName(),
            $this->Client->getCookieJar()
                ->all()
        );

        $this->assertNotEmpty(array_diff($cookieNames, ['MOCKSESSID']));
    }

    public function testSwitchUserAllowsAdminToImpersonateAnotherUser(): void
    {
        $this->allowSupportFor($this->Account);

        $admin = $this->registerUniqueAccount(self::KNOWN_PASSWORD, UserRole::Admin);
        $this->loginClient($this->Client, $admin, 'default');

        $this->switchUser($this->Client, $this->Account->getUsername());

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('http://localhost/dashboard', $this->Client->getResponse()->headers->get('Location'));

        $tokenStorage = self::getContainer()->get('security.token_storage');
        $impersonatedUser = $tokenStorage->getToken()
            ?->getUser();

        $this->assertInstanceOf(Account::class, $impersonatedUser);
        $this->assertSame($this->Account->getUsername(), $impersonatedUser->getUserIdentifier());
    }

    public function testLinksCannotSwitchTheUser(): void
    {
        $this->allowSupportFor($this->Account);

        $admin = $this->registerUniqueAccount(self::KNOWN_PASSWORD, UserRole::Admin);
        $this->loginClient($this->Client, $admin, 'default');

        $this->Client->request('GET', '/dashboard?_switch_user=' . $this->Account->getUsername());

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(
            $admin->getUsername(),
            self::getContainer()->get('security.token_storage')->getToken()?->getUserIdentifier()
        );

        $this->Client->request('GET', '/switch-user?_switch_user=' . $this->Account->getUsername());

        $this->assertStatusCode(405, $this->Client);
    }

    public function testSwitchUserRequiresCsrfToken(): void
    {
        $this->allowSupportFor($this->Account);

        $admin = $this->registerUniqueAccount(self::KNOWN_PASSWORD, UserRole::Admin);
        $this->loginClient($this->Client, $admin, 'default');

        $this->Client->request('POST', '/switch-user', [
            '_switch_user' => $this->Account->getUsername(),
        ]);

        $this->assertStatusCode(403, $this->Client);
    }

    public function testOtherWebsitesCannotSwitchTheUser(): void
    {
        $this->allowSupportFor($this->Account);

        $admin = $this->registerUniqueAccount(self::KNOWN_PASSWORD, UserRole::Admin);
        $this->loginClient($this->Client, $admin, 'default');

        $this->Client->request('POST', '/switch-user', [
            '_switch_user' => $this->Account->getUsername(),
            '_csrf_token' => 'csrf-token',
        ], [], [
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
        ]);

        $this->assertStatusCode(403, $this->Client);
    }

    public function testSwitchUserExitReturnsToOriginalUser(): void
    {
        $this->allowSupportFor($this->Account);

        $admin = $this->registerUniqueAccount(self::KNOWN_PASSWORD, UserRole::Admin);
        $this->loginClient($this->Client, $admin, 'default');

        $this->switchUser($this->Client, $this->Account->getUsername());
        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('http://localhost/dashboard', $this->Client->getResponse()->headers->get('Location'));

        $this->exitImpersonation($this->Client);
        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('http://localhost/dashboard', $this->Client->getResponse()->headers->get('Location'));

        $tokenStorage = self::getContainer()->get('security.token_storage');
        $currentUser = $tokenStorage->getToken()
            ?->getUser();

        $this->assertInstanceOf(Account::class, $currentUser);
        $this->assertSame($admin->getUsername(), $currentUser->getUserIdentifier());
    }

    public function testSwitchUserIsDeniedForNonAdminUser(): void
    {
        $otherAccount = $this->registerUniqueAccount(self::KNOWN_PASSWORD);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->switchUser($this->Client, $otherAccount->getUsername());

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testSwitchUserIsDeniedForAdministratorTarget(): void
    {
        $target = $this->registerUniqueAccount(self::KNOWN_PASSWORD, UserRole::Admin);
        $this->allowSupportFor($target);

        $admin = $this->registerUniqueAccount(self::KNOWN_PASSWORD, UserRole::Admin);
        $this->loginClient($this->Client, $admin, 'default');

        $this->switchUser($this->Client, $target->getUsername());

        $this->assertStatusCode(403, $this->Client);
        $this->assertSame(
            $admin->getUsername(),
            self::getContainer()->get('security.token_storage')->getToken()?->getUserIdentifier()
        );
    }

    public function testSwitchUserIsDeniedWhenTargetAccountDoesNotAllowSupport(): void
    {
        $this->assertFalse($this->Account->getAllowSupport());

        $admin = $this->registerUniqueAccount(self::KNOWN_PASSWORD, UserRole::Admin);
        $this->loginClient($this->Client, $admin, 'default');

        $this->switchUser($this->Client, $this->Account->getUsername());

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testLogoutActionRedirectsToLogin(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/logout');

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('http://localhost/', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testRegisterActionRendersTheRegistrationFormWhenRegistrationIsEnabled(): void
    {
        $crawler = $this->Client->request('GET', '/en/register');

        $this->assertStatusCode(200, $this->Client);
        $this->assertApplicationAssets($crawler, 'registration');
        $this->assertCount(1, $crawler->filter('form[name="registration"]'));
        $this->assertCount(0, $crawler->filter('#registration_termsAccepted'));
        $this->assertGreaterThan(0, $crawler->filter('a[href="/en/privacy"]')->count());
        $this->assertCount(1, $crawler->filter('input[type="hidden"][name="registration[textTimezone]"][data-registration-timezone]'));
        $this->assertCount(1, $crawler->filter('button[type="button"][hidden][data-password-reveal="registration_plainPassword"]'));
        $this->assertCount(1, $crawler->filter('main.ui #registration_plainPassword[autocomplete="new-password"]'));
        $this->assertStringNotContainsString('moment.tz.guess()', (string) $this->Client->getResponse()->getContent());
    }

    #[WithEnvironmentVariable('USER_CAN_REGISTER', 'false')]
    public function testDisabledRegistrationDoesNotOfferTheForm(): void
    {
        $page = $this->Client->request('GET', '/en/register');

        $this->assertStatusCode(200, $this->Client);
        $this->assertApplicationAssets($page);
        $this->assertStringContainsString('Registrations are currently disabled.', $page->text());
        $this->assertCount(0, $page->filter('form[name="registration"]'));
    }

    #[TestWith(['/en/account/recover'])]
    #[TestWith(['/en/privacy'])]
    #[TestWith(['/en/terms'])]
    public function testPublicPagesKeepTheirStylesWithoutApplicationScripts(string $path): void
    {
        $page = $this->Client->request('GET', $path);

        $this->assertStatusCode(200, $this->Client);
        $this->assertApplicationAssets($page);
    }

    public function testRegistrationRequiresAcceptanceOfConfiguredTerms(): void
    {
        $terms = self::getContainer()->get(LegalDocumentStore::class);
        $this->assertInstanceOf(LegalDocumentStore::class, $terms);
        $terms->save(LegalDocument::Terms, 'en', 'text', 'Terms of the local operator.');
        try {
            $page = $this->Client->request('GET', '/en/register');
            $this->assertCount(1, $page->filter('#registration_termsAccepted'));
            $this->assertSame('/en/terms', $page->filter('label[for="registration_termsAccepted"] a')->attr('href'));
            $this->Client->submit($this->registrationForm(false));
            $this->assertStatusCode(200, $this->Client);
            $this->assertStringContainsString('You have to accept our terms of use', (string) $this->Client->getResponse()->getContent());
            $this->assertNull($this->getEntityManager()->getRepository(Account::class)->findOneBy([
                'username' => 'new_runner',
            ]));
            $this->assertEmailCount(0);

            $form = $this->registrationForm();
            $terms->save(LegalDocument::Terms, 'en', 'text', 'Changed terms.');
            $this->Client->submit($form);
            $this->assertStatusCode(200, $this->Client);
            $this->assertStringContainsString('The terms of use have changed.', (string) $this->Client->getResponse()->getContent());
            $this->assertNull($this->getEntityManager()->getRepository(Account::class)->findOneBy([
                'username' => 'new_runner',
            ]));
            $this->assertEmailCount(0);

            $this->submitRegistration();
            $this->assertEmailCount(1);
        } finally {
            $terms->save(LegalDocument::Terms, 'en', 'text', '');
        }
    }

    public function testPrivacyPolicyDoesNotRequireAcceptanceAndRegistrationUsesLocalizedTerms(): void
    {
        $store = self::getContainer()->get(LegalDocumentStore::class);
        $this->assertInstanceOf(LegalDocumentStore::class, $store);
        $store->save(LegalDocument::Privacy, 'de', 'text', 'Datenschutzerklärung.');
        try {
            $page = $this->Client->request('GET', '/de/register');
            $this->assertCount(0, $page->filter('#registration_termsAccepted'));
            $this->assertGreaterThan(0, $page->filter('a[href="/de/privacy"]')->count());
            $store->save(LegalDocument::Terms, 'en', 'text', 'English terms.');
            $page = $this->Client->request('GET', '/de/register');
            $this->assertCount(1, $page->filter('#registration_termsAccepted'));
            $this->assertSame('/de/terms', $page->filter('label[for="registration_termsAccepted"] a')->attr('href'));
            $oldForm = $this->registrationForm(true, 'de');
            $store->save(LegalDocument::Terms, 'de', 'text', 'Deutsche Nutzungsbedingungen.');
            $this->Client->submit($oldForm);
            $this->assertStatusCode(200, $this->Client);
            $this->assertNull($this->getEntityManager()->getRepository(Account::class)->findOneBy([
                'username' => 'new_runner',
            ]));
            $this->assertEmailCount(0);
            $this->Client->submit($this->registrationForm(true, 'de'));
            $this->assertStatusCode(200, $this->Client);
            $this->assertInstanceOf(Account::class, $this->getEntityManager()->getRepository(Account::class)->findOneBy([
                'username' => 'new_runner',
            ]));
        } finally {
            $store->save(LegalDocument::Terms, 'en', 'text', '');
            $store->save(LegalDocument::Terms, 'de', 'text', '');
            $store->save(LegalDocument::Privacy, 'de', 'text', '');
        }
    }

    private function registrationForm(bool $acceptTerms = true, string $language = 'en'): Form
    {
        $page = $this->Client->request('GET', '/' . $language . '/register');

        $form = $page->filter('form[name="registration"]')->form([
            'registration[username]' => 'new_runner',
            'registration[mail]' => 'new_runner@example.test',
            'registration[plainPassword]' => self::KNOWN_PASSWORD,
            'registration[textTimezone]' => 'Europe/Berlin',
        ]);
        if ($form->has('registration[termsAccepted]')) {
            $field = $form->get('registration[termsAccepted]');
            $this->assertInstanceOf(ChoiceFormField::class, $field);
            $acceptTerms ? $field->tick() : $field->untick();
        }

        return $form;
    }

    private function submitRegistration(): Account
    {
        $this->Client->submit($this->registrationForm());

        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $account = $this->getEntityManager()->getRepository(Account::class)->findOneBy([
            'username' => 'new_runner',
        ]);
        $this->assertInstanceOf(Account::class, $account);
        $this->assertSame('new_runner@example.test', $account->getMail());
        $this->assertNotNull($account->getRegisterdate());
        $this->assertSame($account->getRegisterdate(), $account->getLastAction());

        return $account;
    }

    public function testRegistrationRateLimitRejectsPostsAcrossLocalesWithoutCreatingAnAccount(): void
    {
        $this->Client->setServerParameter('REMOTE_ADDR', '198.51.100.40');

        for ($attempt = 0; $attempt < 10; ++$attempt) {
            $locale = $attempt % 2 === 0 ? 'en' : 'de';
            $this->Client->request(
                'POST',
                '/' . $locale . '/register',
                [
                    'registration' => [
                        'username' => 'invalid_registration',
                        'mail' => 'invalid_registration@example.test',
                        'plainPassword' => self::KNOWN_PASSWORD,
                        'textTimezone' => 'Europe/Berlin',
                    ],
                ],
                [],
                [
                    'HTTP_X_FORWARDED_FOR' => '203.0.113.' . ($attempt + 1),
                ]
            );
            $this->assertStatusCode(200, $this->Client);
            $this->assertEmailCount(0);
        }

        $form = $this->registrationForm();
        $this->assertStatusCode(200, $this->Client);
        $this->Client->submit($form);
        $this->assertStatusCode(429, $this->Client);
        $this->assertGreaterThan(0, (int) $this->Client->getResponse()->headers->get('Retry-After'));
        $this->assertEmailCount(0);
        $this->getEntityManager()->clear();
        $this->assertNull($this->getEntityManager()->getRepository(Account::class)->findOneBy([
            'username' => 'new_runner',
        ]));

        $this->Client->setServerParameter('REMOTE_ADDR', '198.51.100.41');
        $account = $this->submitRegistration();
        $this->assertFalse($account->isEnabled());
        $this->assertEmailCount(1);
    }

    public function testRegistrationWithoutJavaScriptUsesTheServerTimezone(): void
    {
        $form = $this->registrationForm();
        $form->setValues([
            'registration[textTimezone]' => '',
        ]);
        $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);
        $account = $this->getEntityManager()->getRepository(Account::class)->findOneBy([
            'username' => 'new_runner',
        ]);
        $this->assertInstanceOf(Account::class, $account);
        $this->assertSame(TimezoneIds::idOf(date_default_timezone_get()), $account->getTimezone());
    }

    public function testRegistrationSendsActivationLinkForTheNewAccount(): void
    {
        $account = $this->submitRegistration();

        $this->assertFalse($account->isEnabled());
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailAddressContains($email, 'To', $account->getMail());
        $this->assertEmailHtmlBodyContains($email, (string) $account->getActivationHash());
        $this->assertEmailHtmlBodyContains($email, '<html lang="en"');
        $this->assertEmailHtmlBodyContains($email, 'alt="Runalyze Next"');
    }

    #[WithEnvironmentVariable('USER_DISABLE_ACCOUNT_ACTIVATION', 'true')]
    public function testRegistrationWithoutActivationEnablesTheAccountImmediately(): void
    {
        $account = $this->submitRegistration();

        $this->assertTrue($account->isEnabled());
        $this->assertEmailCount(0);
    }

    public function testDashboardActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/dashboard');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testDashboardActionIsAccessibleForLoggedInUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/dashboard');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testDashboardActionRendersTheDashboardThroughTwig(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $crawler = $this->Client->request('GET', '/dashboard');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $crawler->filter('[data-runalyze-options][data-runalyze-bootstrap]'));
        $this->assertCount(1, $crawler->filter('progress[data-runalyze-request-progress][hidden][aria-label]:not([value])'));
        $this->assertSame('false', $crawler->filter('[data-runalyze-options]')->attr('data-shared-view'));
        $this->assertSame(
            [
                'addTag' => 'Add a tag',
                'fullscreen' => 'Fullscreen',
                'loadError' => 'There was an error',
                'noResults' => 'No results match',
                'remove' => 'Remove',
                'selectOptions' => 'Select some options',
            ],
            json_decode((string) $crawler->filter('[data-runalyze-options]')->attr('data-texts'), true, flags: JSON_THROW_ON_ERROR)
        );
        $this->assertApplicationAssets($crawler, 'runtime-full');

        $content = (string) $this->Client->getResponse()->getContent();

        $this->assertStringContainsString('id="data-browser"', $content);
        $this->assertStringContainsString('id="statistics"', $content);
        $this->assertStringNotContainsString('Runalyze.init(', $content);
        $this->assertStringNotContainsString('document.addEventListener("touchstart"', $content);
        $this->assertStringNotContainsString('__runalyzeQueueFlush', $content);
        $this->assertStringContainsString('<!DOCTYPE html>', $content);
        $this->assertStringContainsString('id="headline"', $content);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testDashboardRendersMonthlyStatisticsThroughItsTwigTemplate(): void
    {
        $plugin = new PluginEntity()
            ->setKey('RunalyzePluginStat_MonthlyStats')
            ->setType(PluginEntity::TYPE_STAT)
            ->setActive(PluginEntity::STATE_ACTIVE)
            ->setOrder(0)
            ->setAccount($this->Account);
        $this->getEntityManager()->persist($plugin);
        $this->getEntityManager()->flush();

        $pluginId = $this->idOf($plugin);

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $this->Client->request('GET', '/analysis?pluginid=' . $pluginId . '&sport=all');

            $this->assertStatusCode(200, $this->Client);

            $content = (string) $this->Client->getResponse()->getContent();

            $this->assertStringContainsString('Monthly Stats', $content);
            $this->assertStringContainsString('monthly-statistics', $content);
            $this->assertStringContainsString('No activities found.', $content);
            $this->assertSame(1, substr_count($content, 'id="headline"'));
            $this->assertSame(
                ['/plugin/' . $pluginId],
                array_values(array_unique($this->Client->getCrawler()->filter('#statistics-nav a[aria-current=page]')->extract(['href'])))
            );
        } finally {
            $this->getEntityManager()->remove($plugin);
            $this->getEntityManager()->flush();
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testDashboardRendersMonthlyStatisticsWithActivities(): void
    {
        $sport = $this->getEntityManager()
            ->getRepository(Sport::class)
            ->findOneBy([
                'account' => $this->Account,
                'img' => 'icons8-Running',
            ]);

        $this->assertInstanceOf(Sport::class, $sport);

        $training = new Training()
            ->setTime(new DateTimeImmutable('2025-06-01 12:00')->getTimestamp())
            ->setS(3600)
            ->setDistance(10.0)
            ->setSport($sport)
            ->setAccount($this->Account);

        $this->getEntityManager()->persist($training);
        $this->getEntityManager()->flush();

        $plugin = new PluginEntity()
            ->setKey('RunalyzePluginStat_MonthlyStats')
            ->setType(PluginEntity::TYPE_STAT)
            ->setActive(PluginEntity::STATE_ACTIVE)
            ->setOrder(0)
            ->setAccount($this->Account);
        $this->getEntityManager()->persist($plugin);
        $this->getEntityManager()->flush();

        $pluginId = $this->idOf($plugin);

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $this->Client->request('GET', '/analysis?pluginid=' . $pluginId . '&sport=all');

            $this->assertStatusCode(200, $this->Client);

            $content = (string) $this->Client->getResponse()->getContent();

            $this->assertStringContainsString('Monthly Stats', $content);
            $this->assertStringContainsString('monthly-statistics', $content);
            $this->assertStringContainsString('2025', $content);
            $this->assertStringNotContainsString('No activities found.', $content);
        } finally {
            $this->getEntityManager()->remove($plugin);
            $this->getEntityManager()->flush();
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testAnalysisWithoutActiveStatisticsShowsAHint(): void
    {
        foreach ($this->getEntityManager()->getRepository(PluginEntity::class)->findBy([
            'account' => $this->Account,
            'type' => PluginEntity::TYPE_STAT,
        ]) as $statistic) {
            $statistic->setActive(PluginEntity::STATE_INACTIVE);
        }

        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/analysis');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('#statistics-nav'));
        $this->assertSame('There are no statistics available. Activate a plugin in your configuration.', $page->filter('#main .d-alert')->text());
    }

    public function testLinksOfTheDashboardStayInTheSubdirectoryOfTheInstallation(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->request('GET', '/runalyze/dashboard', server: [
            'SCRIPT_NAME' => '/runalyze/index.php',
            'SCRIPT_FILENAME' => '/var/www/public/index.php',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('a[href="/runalyze/plugin/prognosis/calculator"]'));
        $this->assertSame([], $page->filter('a[href^="/"]:not([href^="/runalyze/"])')->extract(['href']));
    }

    public function testDashboardAndPluginSettingsTolerateRetiredInstallations(): void
    {
        $repository = $this->getEntityManager()->getRepository(PluginEntity::class);
        $accountId = $this->idOf($this->Account);
        $retired = [];
        foreach ([PluginEntity::TYPE_PANEL, PluginEntity::TYPE_STAT] as $type) {
            $plugin = new PluginEntity()
                ->setKey('RetiredPlugin_' . $type)
                ->setType($type)
                ->setActive(PluginEntity::STATE_ACTIVE)
                ->setOrder(0)
                ->setAccount($this->Account);
            $this->getEntityManager()->persist($plugin);
            $retired[$type] = $plugin;
        }

        $this->getEntityManager()->flush();
        $statisticId = $retired[PluginEntity::TYPE_STAT]->getId();

        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->request('GET', '/dashboard');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString('RetiredPlugin_', (string) $this->Client->getResponse()->getContent());
        $this->assertCount(1, $page->filter('#panels'));

        $this->Client->xmlHttpRequest('GET', '/plugin/' . $statisticId);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('The plugin could not be found.', (string) $this->Client->getResponse()->getContent());

        $this->Client->request('GET', '/settings/plugins/config?id=' . $statisticId);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Something went wrong', (string) $this->Client->getResponse()->getContent());

        $this->Client->request('GET', '/settings/plugins');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString('RetiredPlugin_', (string) $this->Client->getResponse()->getContent());

        foreach ($retired as $type => $plugin) {
            $this->assertSame($plugin->getId(), $repository->findOneBy([
                'account' => $accountId,
                'key' => 'RetiredPlugin_' . $type,
            ])?->getId());
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPrognoseCalculatorWindowUsesTheInstalledPlugin(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);
        $installationManager->install('RunalyzePluginPanel_Prognose');

        $post = $_POST;
        $_POST = [];

        try {
            $this->Client->request('GET', '/plugin/prognosis/calculator');

            $this->assertStatusCode(200, $this->Client);
            $this->assertStringContainsString('id="prognosis-calculator"', (string) $this->Client->getResponse()->getContent());
            $this->assertSame('vo2max', $this->Client->getCrawler()->filter('select[name="model"] option[selected]')->attr('value'));
            $crawler = $this->Client->getCrawler();
            $this->assertCount(1, $this->Client->getCrawler()->filter('input[name="distances"]'));
            $this->assertCount(1, $this->Client->getCrawler()->filter('input[name="endurance"][checked]'));
            $this->assertCount(1, $crawler->filter('#main form#prognosis-calculator:not(.ajax)'));
            $this->assertCount(1, $crawler->filter('#panels'));
            $this->assertSame(
                '/plugin/prognosis/calculator',
                $this->Client->getCrawler()->filter('form#prognosis-calculator')->attr('action')
            );
            $fieldNames = $this->Client->getCrawler()
                ->filter('#prognosis-calculator')
                ->filter('input[name], select[name]')
                ->each(static fn ($node): ?string => $node->attr('name'));
            $this->assertSame([
                'model',
                'distances',
                'vo2max',
                'endurance-value',
                'endurance',
                'best-result-km',
                'best-result-time',
                'second-best-result-km',
                'second-best-result-time',
            ], $fieldNames);
        } finally {
            $_POST = $post;
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPrognoseCalculatorGetIgnoresStaleGlobalPostValues(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);
        $installationManager->install('RunalyzePluginPanel_Prognose');

        $originalPost = $_POST;
        $_POST = [
            'model' => 'robert-bock',
            'distances' => '999',
        ];

        try {
            $this->Client->request('GET', '/plugin/prognosis/calculator');

            $this->assertStatusCode(200, $this->Client);
            $content = (string) $this->Client->getResponse()->getContent();
            $this->assertStringContainsString('id="prognosis-calculator"', $content);
            $this->assertStringNotContainsString('value="999"', $content);
            $this->assertSame([
                'model' => 'robert-bock',
                'distances' => '999',
            ], $_POST);
        } finally {
            $_POST = $originalPost;
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRechenspieleWindowUsesTheInstalledPlugin(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);
        $installationManager->install('RunalyzePluginPanel_Rechenspiele');

        $this->Client->request('GET', '/plugin/rechenspiele/explanation');

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('id="rechenspiele-calculator"', $content);
        $this->assertStringContainsString('Weekly distance', $content);
        $this->assertStringNotContainsString('&lt;sub&gt;', $content);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRechenspieleShapePlotUsesTheInstalledPlugin(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);
        $installationManager->install('RunalyzePluginPanel_Rechenspiele');

        $this->Client->request('GET', '/plugin/rechenspiele/shape');

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('Shape', $content);
        $this->assertStringContainsString('formlasthalftsb', $content);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRechenspieleAllYearsPlotPersistsMaximaFromTrainingHistory(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);
        $installationManager->install('RunalyzePluginPanel_Rechenspiele');

        $entityManager = $this->getEntityManager();
        $sport = $entityManager->getRepository(Sport::class)->findOneBy([
            'account' => $this->Account,
            'img' => 'icons8-Running',
        ]);
        $this->assertInstanceOf(Sport::class, $sport);

        $timestamp = new DateTimeImmutable('2025-06-01 12:00:00 UTC')->getTimestamp();
        $training = new Training()
            ->setTime($timestamp)
            ->setS(3600)
            ->setDistance(10.0)
            ->setSport($sport)
            ->setAccount($this->Account);
        $entityManager->persist($training);
        $entityManager->flush();

        $training->setTrimp(100);
        $entityManager->flush();

        /** @var ConfigurationUpdater $updater */
        $updater = self::getContainer()->get(ConfigurationUpdater::class);
        $updater->updateStartTime($this->Account, $timestamp);
        $updater->updateMaximalAtl($this->Account, 100);
        $updater->updateMaximalCtl($this->Account, 100);

        $repository = $entityManager->getRepository(Conf::class);
        $repository->updateOrInsert($this->Account, 'trimp', 'ATL_DAYS', '7');
        $repository->updateOrInsert($this->Account, 'trimp', 'CTL_DAYS', '42');
        self::getContainer()->get(ConfigurationManager::class)->reloadCurrentList();

        $this->Client->xmlHttpRequest('GET', '/plugin/rechenspiele/shape?y=all&m=tsb');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('formalltsb', (string) $this->Client->getResponse()->getContent());

        $this->assertSame('25', $repository->findForAccountAndKey($this->Account, 'MAX_ATL')?->getValue());
        $this->assertSame('5', $repository->findForAccountAndKey($this->Account, 'MAX_CTL')?->getValue());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRechenspieleShapePlotOffersMenusAndValidatesQuery(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);
        $installationManager->install('RunalyzePluginPanel_Rechenspiele');

        $this->Client->xmlHttpRequest('GET', '/plugin/rechenspiele/shape?y[]=invalid&m=banister');

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringNotContainsString('id="main"', $content);
        $this->assertStringContainsString('formlasthalfbanister', $content);
        $crawler = $this->Client->getCrawler();
        $this->assertCount(2, $crawler->filter('details'));
        $this->assertSame('/plugin/rechenspiele/shape?y=lasthalf&m=banister', $crawler->filter('details a[aria-current="true"]')->first()->attr('href'));
        $this->assertCount(1, $crawler->filter('details a[href="/plugin/rechenspiele/shape?y=all&m=banister"]'));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPrognoseCalculatorWindowRendersValidCustomDistancePredictionWithoutPersonalBest(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $originalPost = $_POST;
        $_POST = [
            'model' => 'vo2max',
            'distances' => '5.72',
            'best-result-km' => '5.72',
            'best-result-time' => '34:24',
            'second-best-result-km' => '8.9',
            'second-best-result-time' => '53:16',
            'vo2max' => '50',
            'endurance' => '1',
            'endurance-value' => '80',
        ];

        try {
            $this->Client->request('POST', '/plugin/prognosis/calculator', $_POST);

            $this->assertStatusCode(200, $this->Client);
            $content = (string) $this->Client->getResponse()->getContent();
            $this->assertStringContainsString('id="prognosis-calculator"', $content);
            $this->assertStringContainsString('5.72', $content);
            $this->assertSame('5.72', $this->Client->getCrawler()->filter('input[name="distances"]')->attr('value'));
            $this->assertSame(
                '/plugin/prognosis/calculator',
                $this->Client->getCrawler()->filter('form#prognosis-calculator')->attr('action')
            );
            $this->assertSame('50', $this->Client->getCrawler()->filter('input[name="vo2max"]')->attr('value'));
            $this->assertCount(1, $this->Client->getCrawler()->filter('input[name="endurance"][checked]'));
            $this->assertStringContainsString('Best time', $content);
            $this->assertStringNotContainsString('Your input is invalid', $content);
        } finally {
            $_POST = $originalPost;
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPrognoseCalculatorTwigFormEscapesSubmittedFieldsAndKeepsCheckboxUnset(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/plugin/prognosis/calculator', [
            'model' => 'vo2max',
            'distances' => '5',
            'vo2max' => '50',
            'endurance-value' => '80',
            'best-result-time' => '<script>alert(1)</script>',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringNotContainsString('value="<script>', $content);
        $this->assertStringContainsString('&lt;script&gt;', $content);
        $this->assertCount(0, $this->Client->getCrawler()->filter('input[name="endurance"][checked]'));
        $this->assertSame('vo2max', $this->Client->getCrawler()->filter('select[name="model"] option[selected]')->attr('value'));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPrognosisPlotWindowRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/plugin/prognosis/trend');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPrognosisPlotWindowReturnsTwigFragmentForAjaxRequests(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);
        $installationManager->install('RunalyzePluginPanel_Prognose');

        $this->Client->request('GET', '/plugin/prognosis/trend?distance=10', [], [], [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();

        $this->assertStringContainsString('formverlauf_10', $content);
        $this->assertCount(1, $this->Client->getCrawler()->filter('details a[aria-current="true"][href="/plugin/prognosis/trend?distance=10"]'));
        $this->assertStringNotContainsString('<html', $content);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPrognosisPlotWindowUsesTenKilometersAsDefaultWhenConfigured(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);
        $installationManager->install('RunalyzePluginPanel_Prognose');

        $this->Client->request('GET', '/plugin/prognosis/trend');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('formverlauf_10', (string) $this->Client->getResponse()->getContent());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPrognosisPlotWindowWorksWithoutTheOptionalRacePlugin(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);
        $installationManager->install('RunalyzePluginPanel_Prognose');

        $this->Client->request('GET', '/plugin/prognosis/trend?distance=10');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('formverlauf_10', (string) $this->Client->getResponse()->getContent());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPrognosisPlotWindowUsesCustomConfiguredDistances(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);
        $installationManager->install('RunalyzePluginPanel_Prognose');

        $entityManager = $this->getEntityManager();
        $plugin = $entityManager->getRepository(PluginEntity::class)->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Prognose',
        ]);
        $this->assertInstanceOf(PluginEntity::class, $plugin);

        $configuration = new PluginConf()
            ->setPlugin($plugin)
            ->setConfig('distances')
            ->setValue('5.72,8.9');
        $entityManager->persist($configuration);
        $entityManager->flush();

        try {
            $this->Client->request('GET', '/plugin/prognosis/trend?distance=5.72');

            $this->assertStatusCode(200, $this->Client);
            $content = (string) $this->Client->getResponse()->getContent();
            $this->assertStringContainsString('formverlauf_5_72', $content);
            $this->assertStringContainsString('distance=8.9', $content);
        } finally {
            $entityManager->remove($configuration);
            $entityManager->flush();
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPrognosisPlotWindowDefaultsToFirstCustomDistance(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);
        $installationManager->install('RunalyzePluginPanel_Prognose');

        $entityManager = $this->getEntityManager();
        $plugin = $entityManager->getRepository(PluginEntity::class)->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Prognose',
        ]);
        $this->assertInstanceOf(PluginEntity::class, $plugin);

        $configuration = new PluginConf()
            ->setPlugin($plugin)
            ->setConfig('distances')
            ->setValue('5.72,8.9');
        $entityManager->persist($configuration);
        $entityManager->flush();

        try {
            $this->Client->request('GET', '/plugin/prognosis/trend');

            $this->assertStatusCode(200, $this->Client);
            $content = (string) $this->Client->getResponse()->getContent();
            $this->assertStringContainsString('formverlauf_5_72', $content);
            $this->assertStringContainsString('distance=8.9', $content);
        } finally {
            $entityManager->remove($configuration);
            $entityManager->flush();
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    #[TestWith(['RunalyzePluginPanel_Prognose'])]
    #[TestWith(['RunalyzePluginPanel_Rechenspiele'])]
    public function testPanelWindowsRequireInstallationForTheCurrentAccount(string $key): void
    {
        $entityManager = $this->getEntityManager();
        $repository = $entityManager->getRepository(PluginEntity::class);
        $this->assertNotNull($repository->findForAccountAndKey($this->getDefaultAccount(), $key));
        $plugin = $repository->findForAccountAndKey($this->Account, $key);
        $this->assertInstanceOf(PluginEntity::class, $plugin);

        $entityManager->remove($plugin);
        $entityManager->flush();

        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/plugin/' . $key . '/window.plot.php');
        $this->assertStatusCode(404, $this->Client);

        $this->Client->request('GET', '/plugin/' . $key . '/window.php');
        $this->assertStatusCode(404, $this->Client);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPrognosisPlotWindowReadsFunRaceSettingsWhenTheRacePluginIsInstalled(): void
    {
        $entityManager = $this->getEntityManager();
        $running = $this->findSportOf($this->Account, InternalSport::Running);
        $plugin = $this->findPluginOf($this->Account, 'RunalyzePluginStat_Wettkampf');
        $activity = new Training()->setAccount($this->Account)->setSport($running)->setTime(strtotime('yesterday UTC'))
            ->setS(2500.25)->setDistance(10.0);
        $entityManager->persist($activity);
        $entityManager->persist(new Raceresult()->fillFromActivity($activity));
        $entityManager->flush();
        $entityManager->persist(new PluginConf()->setPlugin($plugin)->setConfig('fun_ids')->setValue((string) $activity->getId()));
        $entityManager->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $url = '/plugin/prognosis/trend?distance=10';
        $this->Client->request('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('formverlauf_10', $content);
        $this->assertStringNotContainsString('2500250', $content);

        $entityManager->remove($this->findExisting(PluginEntity::class, $this->idOf($plugin)));
        $entityManager->flush();

        $this->Client->request('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('2500250', (string) $this->Client->getResponse()->getContent());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testGenericPluginIncludeRouteIsNotAvailable(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/plugin/SomePlugin/index.php');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testIndexActionRendersTheDashboardFragmentForAnXmlHttpRequest(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/', [], [], [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ]);

        $this->assertStatusCode(200, $this->Client);

        $content = (string) $this->Client->getResponse()->getContent();

        $this->assertStringContainsString('id="data-browser"', $content);
        $this->assertStringContainsString('id="statistics"', $content);
        $this->assertStringNotContainsString('<!DOCTYPE html>', $content);
        $this->assertStringNotContainsString('data-runalyze-bootstrap', $content);
        $this->assertStringNotContainsString('data-runalyze-request-progress', $content);
        $this->assertStringNotContainsString('id="headline"', $content);
        $this->assertStringNotContainsString('/build/application-', $content);
        $this->assertStringNotContainsString('runalyze-style.css', $content);
    }

    public function testLoginPhpActionRedirectsToDashboard(): void
    {
        $this->Client->request('GET', '/login.php');

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/dashboard', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testUnsubscribeMailActionOffersAFormThatDisablesMails(): void
    {
        $hash = $this->createHashGenerator()
            ->generate($this->Account->getUsername());
        $url = '/unsubscribe/' . urlencode($this->Account->getMail()) . '/' . $hash;

        $page = $this->Client->request('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->Client->request('GET', $url . '/confirm');
        $this->assertStatusCode(405, $this->Client);
        $this->assertTrue($this->findFresh(Account::class, $this->idOf($this->Account))?->getAllowMails());

        $this->Client->submit($page->selectButton('Unsubscribe now')->form());

        $this->assertStatusCode(200, $this->Client);
        $this->assertFalse($this->findFresh(Account::class, $this->idOf($this->Account))?->getAllowMails());
    }

    public function testUnsubscribeMailActionShowsFailurePageForAnInvalidHash(): void
    {
        $this->Client->request('GET', '/unsubscribe/' . urlencode($this->Account->getMail()) . '/not-a-valid-hash');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testUnsubscribeMailActionShowsFailurePageForAnUnknownMailAddress(): void
    {
        $hash = $this->createHashGenerator()
            ->generate('someone-who-does-not-exist');

        $this->Client->request('GET', '/unsubscribe/unknown@example.test/' . $hash);

        $this->assertStatusCode(200, $this->Client);
    }

    public function testUnsubscribeMailConfirmActionDisablesMailsForAValidHash(): void
    {
        $this->assertTrue($this->Account->getAllowMails());

        $hash = $this->createHashGenerator()
            ->generate($this->Account->getUsername());

        $this->Client->request('POST', '/unsubscribe/' . urlencode($this->Account->getMail()) . '/' . $hash . '/confirm');

        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()
            ->clear();
        $reloadedAccount = $this->getEntityManager()
            ->getRepository(Account::class)->find($this->Account->getId());
        $this->assertInstanceOf(Account::class, $reloadedAccount);
        $this->assertFalse($reloadedAccount->getAllowMails());
    }

    public function testUnsubscribeMailConfirmActionDoesNotDisableMailsForAnInvalidHash(): void
    {
        $this->assertTrue($this->Account->getAllowMails());

        $this->Client->request('POST', '/unsubscribe/' . urlencode($this->Account->getMail()) . '/not-a-valid-hash/confirm');

        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()
            ->clear();
        $reloadedAccount = $this->getEntityManager()
            ->getRepository(Account::class)->find($this->Account->getId());
        $this->assertInstanceOf(Account::class, $reloadedAccount);
        $this->assertTrue($reloadedAccount->getAllowMails());
    }

    public function testFeedbackActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/feedback');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testFeedbackActionReturns404WhenNoRecipientIsConfigured(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/feedback');

        $this->assertStatusCode(404, $this->Client);
    }

    #[WithEnvironmentVariable('FEEDBACK_MAIL', 'feedback@example.test')]
    public function testFeedbackIsSentToTheConfiguredRecipient(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->request('GET', '/feedback');
        $form = $page->filter('form[name="feedback"]')->form([
            'feedback[message]' => 'Please add another chart.',
        ]);

        $this->Client->submit($form);

        $this->assertStatusCode(303, $this->Client);
        $this->assertSame('/feedback', $this->Client->getResponse()->headers->get('Location'));
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailAddressContains($email, 'To', 'feedback@example.test');
        $this->assertEmailAddressContains($email, 'Reply-To', $this->Account->getMail());
        $this->assertEmailTextBodyContains($email, 'Please add another chart.');

        $page = $this->Client->followRedirect();
        $this->assertSame('Thanks for sharing your thoughts!', trim($page->filter('.flash-messages')->text()));
        $this->assertCount(1, $page->filter('form[name="feedback"]'));
    }

    #[WithEnvironmentVariable('FEEDBACK_MAIL', 'feedback@example.test')]
    public function testEmptyFeedbackIsNotSentAndShowsTheError(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/feedback');

        $page = $this->Client->submitForm('Send feedback', [
            'feedback[message]' => '',
        ]);

        $this->assertStatusCode(422, $this->Client);
        $this->assertEmailCount(0);
        $this->assertStringContainsString('An empty feedback makes no sense.', $page->filter('form[name="feedback"]')->text());
        $this->assertStringNotContainsString('Thanks for sharing your thoughts!', $page->text());
    }

    public function testSwitchedUserStaysLoggedInOnTheFollowingRequest(): void
    {
        $this->allowSupportFor($this->Account);

        $admin = $this->registerUniqueAccount(self::KNOWN_PASSWORD, UserRole::Admin);
        $this->loginClient($this->Client, $admin, 'default');

        $this->switchUser($this->Client, $this->Account->getUsername());
        $this->assertStatusCode(302, $this->Client);

        $this->Client->request('GET', '/dashboard');

        $this->assertStatusCode(200, $this->Client);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testDashboardRendersSportlerPanelThroughTheTwigTemplate(): void
    {
        $plugin = $this->getEntityManager()->getRepository(PluginEntity::class)->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Sportler',
        ]);

        $this->assertInstanceOf(PluginEntity::class, $plugin);
        $configuration = new PluginConf()
            ->setPlugin($plugin)
            ->setConfig('wunschgewicht')
            ->setValue('75');
        $this->getEntityManager()->persist($configuration);

        $user = new User()
            ->setAccount($this->Account)
            ->setTime(time())
            ->setWeight(70.5)
            ->setPulseRest(55)
            ->setPulseMax(190)
            ->setFat(20.0)
            ->setWater(55.0)
            ->setMuscles(40.0);

        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $this->Client->request('GET', '/dashboard');

            $this->assertStatusCode(200, $this->Client);

            $content = (string) $this->Client->getResponse()->getContent();

            $this->assertCount(1, $this->Client->getCrawler()->filter('#panel-' . $plugin->getId() . '.panel.dont-reload-for-training'));
            $this->assertStringContainsString('Body values', $content);
            $reload = $this->Client->getCrawler()->filter('#panel-' . $plugin->getId() . ' [data-runalyze-plugin-reload="' . $plugin->getId() . '"]');
            $this->assertCount(1, $reload);
            $this->assertNull($reload->attr('onclick'));
            $chart = $this->Client->getCrawler()->filter('#sportler_weights-' . $plugin->getId());
            $this->assertCount(1, $chart);
            $specification = json_decode((string) $chart->attr('data-runalyze-chart'), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('Weight', $specification['series'][0]['name']);
            $this->assertSame('Resting HR', $specification['series'][1]['name']);
            $this->assertSame(75, $specification['series'][0]['target']);
            $this->assertContains([$user->getTime() * 1000, 70.5], $specification['series'][0]['data']);
            $this->assertContains([$user->getTime() * 1000, 55], $specification['series'][1]['data']);

            $composition = $this->Client->getCrawler()->filter('#sportler_analyse-' . $plugin->getId());
            $this->assertCount(1, $composition);
            $compositionSpecification = json_decode((string) $composition->attr('data-runalyze-chart'), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(['Fat', 'Water', 'Muscles'], array_column($compositionSpecification['series'], 'name'));
            $this->assertContains([$user->getTime() * 1000, 20.0], $compositionSpecification['series'][0]['data']);
            $this->assertContains([$user->getTime() * 1000, 55.0], $compositionSpecification['series'][1]['data']);
            $this->assertContains([$user->getTime() * 1000, 40.0], $compositionSpecification['series'][2]['data']);
        } finally {
            $this->getEntityManager()->remove($user);
            $this->getEntityManager()->remove($configuration);
            $this->getEntityManager()->flush();
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testDashboardRendersSportsPanelThroughThePluginTemplate(): void
    {
        $repository = $this->getEntityManager()->getRepository(PluginEntity::class);
        $plugin = $repository->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Sports',
        ]);
        $created = ! $plugin instanceof PluginEntity;

        if ($created) {
            $plugin = new PluginEntity()
                ->setKey('RunalyzePluginPanel_Sports')
                ->setType(PluginEntity::TYPE_PANEL)
                ->setActive(PluginEntity::STATE_ACTIVE)
                ->setOrder(1)
                ->setAccount($this->Account);
            $this->getEntityManager()->persist($plugin);
            $this->getEntityManager()->flush();
        }

        $this->assertInstanceOf(PluginEntity::class, $plugin);
        $originalActive = $plugin->getActive();
        $plugin->setActive(PluginEntity::STATE_ACTIVE);
        $this->getEntityManager()->flush();

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $this->Client->request('GET', '/dashboard');

            $this->assertStatusCode(200, $this->Client);

            $content = (string) $this->Client->getResponse()->getContent();

            $this->assertCount(1, $this->Client->getCrawler()->filter('#panel-' . $plugin->getId() . '.panel:not(.dont-reload-for-training)'));
            $this->assertStringContainsString('id="sports_0"', $content);
            $this->assertStringContainsString('id="sports_3"', $content);
        } finally {
            if ($created) {
                $this->getEntityManager()->remove($plugin);
            } else {
                $plugin->setActive($originalActive);
            }

            $this->getEntityManager()->flush();
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testDashboardRendersEquipmentPanelThroughThePluginTemplate(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $pluginRepository = $this->getEntityManager()->getRepository(PluginEntity::class);
        $plugin = $pluginRepository->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Equipment',
        ]);
        $created = ! $plugin instanceof PluginEntity;

        if ($created) {
            /** @var PluginInstallationManager $installationManager */
            $installationManager = self::getContainer()->get(PluginInstallationManager::class);
            $this->assertTrue($installationManager->install('RunalyzePluginPanel_Equipment'));
            $plugin = $pluginRepository->findOneBy([
                'account' => $this->Account,
                'key' => 'RunalyzePluginPanel_Equipment',
            ]);
        }

        $this->assertInstanceOf(PluginEntity::class, $plugin);
        $originalActive = $plugin->getActive();
        $plugin->setActive(PluginEntity::STATE_ACTIVE);

        $firstType = new EquipmentType()
            ->setName('Running shoes')
            ->setMaxKm(500)
            ->setAccount($this->Account);
        $secondType = new EquipmentType()
            ->setName('Cycling shoes')
            ->setMaxKm(1000)
            ->setAccount($this->Account);

        $activeEquipment = new Equipment()
            ->setName('Trail shoes')
            ->setAccount($this->Account)
            ->setType($firstType)
            ->setDistance(250.0)
            ->setTime(3600);
        $inactiveEquipment = new Equipment()
            ->setName('Old shoes')
            ->setAccount($this->Account)
            ->setType($firstType)
            ->setDistance(100.0)
            ->setTime(1800)
            ->setDateEnd(new \DateTime('2025-01-01'));

        $this->getEntityManager()->persist($firstType);
        $this->getEntityManager()->persist($secondType);
        $this->getEntityManager()->persist($activeEquipment);
        $this->getEntityManager()->persist($inactiveEquipment);
        $this->getEntityManager()->flush();

        $configuration = new PluginConf()
            ->setPlugin($plugin)
            ->setConfig('type')
            ->setValue((string) $firstType->getId());
        $this->getEntityManager()->persist($configuration);
        $this->getEntityManager()->flush();
        $pluginId = $this->idOf($plugin);
        $firstTypeId = $this->idOf($firstType);
        $secondTypeId = $this->idOf($secondType);
        $activeEquipmentId = $this->idOf($activeEquipment);
        $inactiveEquipmentId = $this->idOf($inactiveEquipment);

        try {
            $this->Client->request('GET', '/dashboard');

            $this->assertStatusCode(200, $this->Client);

            $content = (string) $this->Client->getResponse()->getContent();

            $panel = $this->Client->getCrawler()->filter('#panel-' . $plugin->getId() . '.panel:not(.dont-reload-for-training)');
            $this->assertCount(1, $panel);
            $this->assertCount(1, $panel->filter('a[href="/settings/equipment"]:not(.window)'));
            $this->assertCount(1, $panel->filter('a[href="/settings/equipment/category/' . $firstTypeId . '/table"]:not(.window)'));
            $this->assertStringContainsString('Trail shoes', $content);
            $this->assertStringContainsString('Show/Hide unused equipment', $content);
            $this->assertStringContainsString('Old shoes', $content);
            $this->assertStringContainsString('equipmentid=' . $activeEquipment->getId(), $content);

            $this->Client->request('GET', '/plugin/' . $plugin->getId() . '?type=' . $secondType->getId());

            $this->assertStatusCode(200, $this->Client);

            $storedConfiguration = $this->getEntityManager()->getRepository(PluginConf::class)->findOneBy([
                'plugin' => $plugin,
                'config' => 'type',
            ]);

            $this->assertInstanceOf(PluginConf::class, $storedConfiguration);
            $this->assertSame((string) $secondType->getId(), $storedConfiguration->getValue());
        } finally {
            $entityManager = $this->getEntityManager();

            foreach ([$activeEquipmentId, $inactiveEquipmentId] as $equipmentId) {
                $equipmentToRemove = $entityManager->find(Equipment::class, $equipmentId);

                if ($equipmentToRemove instanceof Equipment) {
                    $entityManager->remove($equipmentToRemove);
                }
            }

            $configurationToRemove = $entityManager->getRepository(PluginConf::class)->findOneBy([
                'plugin' => $pluginId,
                'config' => 'type',
            ]);

            if ($configurationToRemove instanceof PluginConf) {
                $entityManager->remove($configurationToRemove);
            }

            foreach ([$firstTypeId, $secondTypeId] as $equipmentTypeId) {
                $equipmentTypeToRemove = $entityManager->find(EquipmentType::class, $equipmentTypeId);

                if ($equipmentTypeToRemove instanceof EquipmentType) {
                    $entityManager->remove($equipmentTypeToRemove);
                }
            }

            $pluginToUpdate = $entityManager->find(PluginEntity::class, $pluginId);

            if ($pluginToUpdate instanceof PluginEntity) {
                if ($created) {
                    $entityManager->remove($pluginToUpdate);
                } else {
                    $pluginToUpdate->setActive($originalActive);
                }
            }

            $entityManager->flush();
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testDashboardRendersRechenspieleThroughThePluginTemplate(): void
    {
        $repository = $this->getEntityManager()->getRepository(PluginEntity::class);
        $plugin = $repository->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Rechenspiele',
        ]);
        $created = ! $plugin instanceof PluginEntity;

        if ($created) {
            $plugin = new PluginEntity()
                ->setKey('RunalyzePluginPanel_Rechenspiele')
                ->setType(PluginEntity::TYPE_PANEL)
                ->setActive(PluginEntity::STATE_ACTIVE)
                ->setOrder(1)
                ->setAccount($this->Account);
            $this->getEntityManager()->persist($plugin);
            $this->getEntityManager()->flush();
        }

        $this->assertInstanceOf(PluginEntity::class, $plugin);
        $originalActive = $plugin->getActive();
        $plugin->setActive(PluginEntity::STATE_ACTIVE);
        $this->getEntityManager()->flush();

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $this->Client->request('GET', '/dashboard');

            $this->assertStatusCode(200, $this->Client);

            $content = (string) $this->Client->getResponse()->getContent();
            $this->assertCount(1, $this->Client->getCrawler()->filter('#panel-' . $plugin->getId() . '.panel:not(.dont-reload-for-training)'));
            $this->assertStringContainsString('id="rechenspiele-values"', $content);
            $this->assertStringContainsString('/plugin/rechenspiele/shape', $content);
        } finally {
            if ($created) {
                $this->getEntityManager()->remove($plugin);
            } else {
                $plugin->setActive($originalActive);
            }

            $this->getEntityManager()->flush();
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testDashboardRendersTagsSummaryThroughThePluginTemplate(): void
    {
        $repository = $this->getEntityManager()->getRepository(PluginEntity::class);
        $plugin = $repository->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_TagsSummary',
        ]);
        $created = ! $plugin instanceof PluginEntity;

        if ($created) {
            $plugin = new PluginEntity()
                ->setKey('RunalyzePluginPanel_TagsSummary')
                ->setType(PluginEntity::TYPE_PANEL)
                ->setActive(PluginEntity::STATE_ACTIVE)
                ->setOrder(1)
                ->setAccount($this->Account);
            $this->getEntityManager()->persist($plugin);
            $this->getEntityManager()->flush();
        }

        $this->assertInstanceOf(PluginEntity::class, $plugin);
        $originalActive = $plugin->getActive();
        $plugin->setActive(PluginEntity::STATE_ACTIVE);
        $this->getEntityManager()->flush();

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $this->Client->request('GET', '/dashboard');

            $this->assertStatusCode(200, $this->Client);

            $content = (string) $this->Client->getResponse()->getContent();
            $this->assertCount(1, $this->Client->getCrawler()->filter('#panel-' . $plugin->getId() . '.panel:not(.dont-reload-for-training)'));
            $this->assertStringContainsString('id="tags-summary"', $content);
            $this->assertStringContainsString('tagssummary_timescale', $content);
        } finally {
            if ($created) {
                $this->getEntityManager()->remove($plugin);
            } else {
                $plugin->setActive($originalActive);
            }

            $this->getEntityManager()->flush();
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testDashboardRendersPrognosisPanelThroughThePluginTemplate(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $repository = $this->getEntityManager()->getRepository(PluginEntity::class);
        $plugin = $repository->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Prognose',
        ]);
        $created = ! $plugin instanceof PluginEntity;

        if ($created) {
            /** @var PluginInstallationManager $installationManager */
            $installationManager = self::getContainer()->get(PluginInstallationManager::class);
            $installationManager->install('RunalyzePluginPanel_Prognose');
            $plugin = $repository->findOneBy([
                'account' => $this->Account,
                'key' => 'RunalyzePluginPanel_Prognose',
            ]);
        }

        $this->assertInstanceOf(PluginEntity::class, $plugin);
        $originalActive = $plugin->getActive();
        $plugin->setActive(PluginEntity::STATE_ACTIVE);
        $this->getEntityManager()->flush();

        try {
            $this->Client->request('GET', '/dashboard');

            $this->assertStatusCode(200, $this->Client);

            $content = (string) $this->Client->getResponse()->getContent();

            $this->assertCount(1, $this->Client->getCrawler()->filter('#panel-' . $plugin->getId() . '.panel:not(.dont-reload-for-training)'));
            $this->assertStringContainsString('Prognosis', $content);
            $this->assertCount(1, $this->Client->getCrawler()->selectLink('Prognosis calculator'));
        } finally {
            if ($created) {
                $this->getEntityManager()->remove($plugin);
            } else {
                $plugin->setActive($originalActive);
            }

            $this->getEntityManager()->flush();
        }
    }

    public function testSwitchUserRequiresLogin(): void
    {
        $this->Client->request('POST', '/switch-user', [
            '_switch_user' => $this->Account->getUsername(),
        ]);

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('http://localhost/en/login', $this->Client->getResponse()->headers->get('Location'));
    }
}
