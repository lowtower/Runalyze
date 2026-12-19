<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\EventListener;

use Locale;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\EventListener\UserLocaleListener;
use Runalyze\Bundle\CoreBundle\Services\SupportedLocales;
use Runalyze\Bundle\CoreBundle\Services\UserLocaleSynchronizer;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Event\InteractiveLoginEvent;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Translation\Translator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class UserLocaleListenerTest extends TestCase
{
    private string|false $previousNumericLocale;

    private string $previousDefaultLocale;

    private Translator $translator;

    private Session $session;

    private Request $request;

    private UserLocaleListener $listener;

    protected function setUp(): void
    {
        $this->previousNumericLocale = setlocale(LC_NUMERIC, '0');
        $this->previousDefaultLocale = Locale::getDefault();

        $this->session = new Session(new MockArraySessionStorage());
        $this->request = new Request();
        $this->request->setSession($this->session);

        $this->request->setLocale('en');

        $this->translator = new Translator('en');
        $this->translator->addLoader('array', new ArrayLoader());
        $this->translator->addResource('array', [
            'Greeting' => 'Hello',
        ], 'en');
        $this->translator->addResource('array', [
            'Greeting' => 'Hallo',
        ], 'de');
        $localeSwitcher = new LocaleSwitcher('en', [$this->translator]);

        $supportedLocales = new SupportedLocales(require dirname(__DIR__, 3) . '/config/locales.php');

        $this->listener = new UserLocaleListener(new UserLocaleSynchronizer($localeSwitcher, $supportedLocales));
    }

    protected function tearDown(): void
    {
        if ($this->previousNumericLocale !== false) {
            setlocale(LC_NUMERIC, $this->previousNumericLocale);
        }

        Locale::setDefault($this->previousDefaultLocale);
    }

    private function createAccount(string $language): Account
    {
        return new Account(1_700_000_000)->setLanguage($language);
    }

    private function login(UserInterface $user): void
    {
        $token = new UsernamePasswordToken($user, 'default', ['ROLE_USER']);

        $this->listener->onInteractiveLogin(new InteractiveLoginEvent($this->request, $token));
    }

    public function testLoginStoresLanguageOfAccountInSessionAndAppliesIt(): void
    {
        setlocale(LC_NUMERIC, 'C.UTF-8', 'C.utf8', 'C');

        $this->login($this->createAccount('de'));

        $this->assertSame('de', $this->session->get('_locale'));
        $this->assertSame('de', $this->request->getLocale());
        $this->assertSame('de', $this->request->attributes->get('_locale'));
        $this->assertSame('de', $this->translator->getLocale());
        $this->assertSame('Hallo', $this->translator->trans('Greeting'));
        $this->assertSame('C', setlocale(LC_NUMERIC, '0'));
        $this->assertSame('1.50', sprintf('%.2f', 1.5));
    }

    public function testSwitchingUserStoresLanguageOfTargetAccountInSessionAndAppliesIt(): void
    {
        $this->listener->onSwitchUser(new SwitchUserEvent($this->request, $this->createAccount('de')));

        $this->assertSame('de', $this->session->get('_locale'));
        $this->assertSame('de', $this->request->getLocale());
        $this->assertSame('de', $this->request->attributes->get('_locale'));
        $this->assertSame('de', $this->translator->getLocale());
        $this->assertSame('Hallo', $this->translator->trans('Greeting'));
    }

    public function testLoginOfAccountWithoutLanguageLeavesSessionUntouched(): void
    {
        $this->login($this->createAccount(''));

        $this->assertFalse($this->session->isStarted());
    }

    public function testLoginOfUserThatIsNoAccountLeavesSessionUntouched(): void
    {
        $this->login(new InMemoryUser('memory-user', 'password'));

        $this->assertFalse($this->session->isStarted());
    }

    public function testSwitchingToUserThatIsNoAccountLeavesSessionUntouched(): void
    {
        $this->listener->onSwitchUser(new SwitchUserEvent($this->request, new InMemoryUser('memory-user', 'password')));

        $this->assertFalse($this->session->isStarted());
    }

    public function testSwitchingBackToOriginalAccountRestoresEnglishTranslation(): void
    {
        $this->login($this->createAccount('de'));

        $this->listener->onSwitchUser(new SwitchUserEvent($this->request, $this->createAccount('en')));

        $this->assertSame('en', $this->session->get('_locale'));
        $this->assertSame('en', $this->request->getLocale());
        $this->assertSame('en', $this->request->attributes->get('_locale'));
        $this->assertSame('en', $this->translator->getLocale());
        $this->assertSame('Hello', $this->translator->trans('Greeting'));
    }

    public function testUnsupportedAccountLanguageLeavesLocaleAndSessionUntouched(): void
    {
        $this->login($this->createAccount('xx-not-supported'));

        $this->assertFalse($this->session->isStarted());
        $this->assertSame('en', $this->request->getLocale());
        $this->assertSame('Hello', $this->translator->trans('Greeting'));
    }

    public function testLoginWithoutSessionThrowsSessionNotFoundException(): void
    {
        $token = new UsernamePasswordToken($this->createAccount('de'), 'default', ['ROLE_USER']);

        $this->expectException(SessionNotFoundException::class);

        $this->listener->onInteractiveLogin(new InteractiveLoginEvent(new Request(), $token));
    }
}
