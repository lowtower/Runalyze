<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\EventListener;

use Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\EventListener\LocaleListener;
use Runalyze\Bundle\CoreBundle\Services\SupportedLocales;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Controller\ControllerResolver;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\EventListener\LocaleAwareListener;
use Symfony\Component\HttpKernel\EventListener\LocaleListener as SymfonyLocaleListener;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RequestContextAwareInterface;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class LocaleListenerTest extends TestCase
{
    private string|false $previousNumericLocale;

    private LocaleListener $listener;

    private RequestStack $requestStack;

    protected function setUp(): void
    {
        $this->previousNumericLocale = setlocale(LC_NUMERIC, '0');
        $this->requestStack = new RequestStack();

        $this->listener = new LocaleListener(new SupportedLocales(require dirname(__DIR__, 3) . '/config/locales.php'), $this->requestStack);
    }

    protected function tearDown(): void
    {
        if ($this->previousNumericLocale !== false) {
            setlocale(LC_NUMERIC, $this->previousNumericLocale);
        }
    }

    private function handle(Request $request): void
    {
        $this->listener->onKernelRequest(
            new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST)
        );
    }

    private function createSession(?string $storedLocale = null): Session
    {
        $session = new Session(new MockArraySessionStorage());

        if ($storedLocale !== null) {
            $session->set('_locale', $storedLocale);
        }

        return $session;
    }

    private function createRequest(?Session $session, bool $hasPreviousSession): Request
    {
        $request = new Request();
        $request->setDefaultLocale('en');

        if ($session instanceof Session) {
            $request->setSession($session);

            if ($hasPreviousSession) {
                $request->cookies->set($session->getName(), 'id-of-an-existing-session');
            }
        }

        return $request;
    }

    public function testRequestWithoutSessionGetsLocaleAndDoesNotFail(): void
    {
        $request = $this->createRequest(null, false);

        $this->handle($request);

        $this->assertSame('en', $request->getLocale());
        $this->assertSame('en', $request->attributes->get('_locale'));
    }

    public function testRequestWithoutPreviousSessionDoesNotStartTheSession(): void
    {
        $session = $this->createSession();
        $request = $this->createRequest($session, false);

        $this->handle($request);

        $this->assertFalse($session->isStarted());
    }

    public function testRequestWithoutPreviousSessionStillGetsLocaleOnRequestAndAttributes(): void
    {
        $request = $this->createRequest($this->createSession(), false);

        $this->handle($request);

        $this->assertSame('en', $request->getLocale());
        $this->assertSame('en', $request->attributes->get('_locale'));
    }

    public function testSessionLocaleWithoutSessionCookieIsIgnored(): void
    {
        $session = $this->createSession('de');
        $request = $this->createRequest($session, false);

        $this->handle($request);

        $this->assertSame('en', $request->getLocale());
        $this->assertSame('de', $session->get('_locale'), 'a session that was not sent by the client must stay untouched');
    }

    #[DataProvider('storedAndOtherLocales')]
    public function testPreviousSessionLocaleIsUsed(string $storedLocale, string $otherLocale): void
    {
        $session = $this->createSession($storedLocale);
        $request = $this->createRequest($session, true);
        $request->setDefaultLocale($otherLocale);

        $this->handle($request);

        $this->assertSame($storedLocale, $request->getLocale());
        $this->assertSame($storedLocale, $request->attributes->get('_locale'));
        $this->assertSame($storedLocale, $session->get('_locale'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function storedAndOtherLocales(): iterable
    {
        yield 'german stored while english is default' => ['de', 'en'];
        yield 'english stored while german is default' => ['en', 'de'];
    }

    public function testPreviousSessionWithoutStoredLocaleReceivesTheDetectedLocale(): void
    {
        $session = $this->createSession();
        $session->set('something-else', 'value');

        $request = $this->createRequest($session, true);

        $this->handle($request);

        $this->assertSame('en', $session->get('_locale'));
        $this->assertSame('en', $request->getLocale());
        $this->assertSame('value', $session->get('something-else'));
    }

    #[DataProvider('routeLocales')]
    public function testLocaleFromRouteIsUsedAndRememberedEvenWithoutPreviousSession(string $routeLocale): void
    {
        $session = $this->createSession();
        $request = $this->createRequest($session, false);
        $request->attributes->set('_locale', $routeLocale);

        $this->handle($request);

        $this->assertSame($routeLocale, $request->getLocale());
        $this->assertSame($routeLocale, $session->get('_locale'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function routeLocales(): iterable
    {
        yield 'german' => ['de'];
        yield 'english' => ['en'];
    }

    public function testLocaleFromRouteWinsOverLocaleOfPreviousSession(): void
    {
        $session = $this->createSession('de');
        $request = $this->createRequest($session, true);
        $request->attributes->set('_locale', 'en');

        $this->handle($request);

        $this->assertSame('en', $request->getLocale());
        $this->assertSame('en', $session->get('_locale'));
    }

    public function testRouteLocaleOnRequestWithoutSessionDoesNotFail(): void
    {
        $request = $this->createRequest(null, false);
        $request->attributes->set('_locale', 'de');

        $this->handle($request);

        $this->assertSame('de', $request->getLocale());
    }

    /**
     * @param list<string>|string|null $queryLocale
     */
    #[DataProvider('requestLocaleScenarios')]
    public function testLocaleIsResolvedFromRequest(
        ?string $routeLocale,
        ?string $sessionLocale,
        string|array|null $queryLocale,
        ?string $cookieLocale,
        string $acceptLanguage,
        string $expectedLocale
    ): void {
        $request = $this->createRequest($this->createSession($sessionLocale), true);
        $request->setDefaultLocale('en');

        if ($routeLocale !== null) {
            $request->attributes->set('_locale', $routeLocale);
        }

        if ($queryLocale !== null) {
            $request->query->set('lang', $queryLocale);
        }

        if ($cookieLocale !== null) {
            $request->cookies->set('lang', $cookieLocale);
        }

        $request->headers->set('Accept-Language', $acceptLanguage);

        $this->handle($request);

        $this->assertSame($expectedLocale, $request->getLocale());
        $this->assertSame($expectedLocale, $request->attributes->get('_locale'));
        $this->assertSame($expectedLocale, $request->getSession()->get('_locale'));
    }

    /**
     * @return iterable<string, array{?string, ?string, list<string>|string|null, ?string, string, string}>
     */
    public static function requestLocaleScenarios(): iterable
    {
        yield 'route wins' => ['fr', 'pl', 'de', 'it', 'es', 'fr'];
        yield 'session wins' => [null, 'pl', 'de', 'it', 'es', 'pl'];
        yield 'query wins' => [null, null, 'de', 'it', 'es', 'de'];
        yield 'cookie wins' => [null, null, null, 'it', 'es', 'it'];
        yield 'regional browser language' => [null, null, null, null, 'fr-FR,es;q=0.8', 'fr'];
        yield 'weighted browser language' => [null, null, null, null, 'de;q=0.5,es;q=0.9', 'es'];
        yield 'invalid query falls back to cookie' => [null, null, 'xx', 'it', 'es', 'it'];
        yield 'unsupported browser preference is skipped' => [null, null, null, null, 'ja,fr;q=0.8', 'fr'];
        yield 'invalid values fall back' => ['xx', 'xx', 'xx', 'xx', 'ja', 'en'];
        yield 'array query ignored' => [null, null, ['fr'], 'it', 'de', 'it'];
        yield 'invalid route falls back to session' => ['xx', 'pl', 'de', null, 'en', 'pl'];
    }

    public function testAnonymousRequestsDoNotReusePreviousLocaleOrRequestGlobals(): void
    {
        $previousGet = $_GET;
        $previousCookie = $_COOKIE;
        $previousServer = $_SERVER;

        try {
            $_GET['lang'] = 'it';
            $_COOKIE['lang'] = 'es';
            $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'pl';

            $firstRequest = new Request();
            $firstRequest->headers->set('Accept-Language', 'de');
            $this->handle($firstRequest);
            $this->assertSame('de', $firstRequest->getLocale());

            $nextRequest = new Request();
            $nextRequest->setDefaultLocale('fr');
            $this->handle($nextRequest);

            $this->assertSame('fr', $nextRequest->getLocale());
            $this->assertSame('fr', $nextRequest->attributes->get('_locale'));
        } finally {
            $_GET = $previousGet;
            $_COOKIE = $previousCookie;
            $_SERVER = $previousServer;
        }
    }

    public function testLocaleSelectionRespectsInjectedSupportedLanguages(): void
    {
        $listener = new LocaleListener(new SupportedLocales([
            'en' => [
                'name' => 'English',
                'locale' => 'en_US.utf-8',
            ],
        ]), $this->requestStack);
        $request = new Request();
        $request->query->set('lang', 'de');
        $request->headers->set('Accept-Language', 'fr');

        $listener->onKernelRequest(
            new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST)
        );

        $this->assertSame('en', $request->getLocale());
        $this->assertSame('en', $request->attributes->get('_locale'));
    }

    public function testNumericLocaleRemainsIndependentOfSelectedLanguage(): void
    {
        setlocale(LC_NUMERIC, 'C.UTF-8', 'C.utf8', 'C');

        $request = new Request();
        $request->query->set('lang', 'de');

        $this->handle($request);

        $this->assertSame('de', $request->getLocale());
        $this->assertSame('C', setlocale(LC_NUMERIC, '0'));
        $this->assertSame('1.50', sprintf('%.2f', 1.5));
    }

    #[DataProvider('changedLanguageCookieScenarios')]
    public function testResponseSetsLanguageCookieWhenChanged(?string $previousCookie, bool $secure): void
    {
        $request = Request::create($secure ? 'https://localhost/' : 'http://localhost/');
        $request->query->set('lang', 'de');

        if ($previousCookie !== null) {
            $request->cookies->set('lang', $previousCookie);
        }

        $this->handle($request);

        $response = new Response('', headers: [
            'Cache-Control' => 'public, max-age=60',
        ]);
        $this->handleResponse($request, $response);

        $cookies = $response->headers->getCookies();
        $this->assertCount(1, $cookies);
        $cookie = $cookies[0];
        $this->assertSame('lang', $cookie->getName());
        $this->assertSame('de', $cookie->getValue());
        $this->assertSame('/', $cookie->getPath());
        $this->assertSame(0, $cookie->getExpiresTime());
        $this->assertSame($secure, $cookie->isSecure());
        $this->assertFalse($cookie->isHttpOnly());
        $this->assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertFalse($response->headers->hasCacheControlDirective('public'));
    }

    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function changedLanguageCookieScenarios(): iterable
    {
        yield 'new cookie over HTTP' => [null, false];
        yield 'new cookie over HTTPS' => [null, true];
        yield 'changed cookie' => ['en', true];
        yield 'invalid cookie' => ['xx', false];
    }

    public function testResponseDoesNotRewriteUnchangedLanguageCookie(): void
    {
        $request = new Request();
        $request->cookies->set('lang', 'de');
        $this->handle($request);

        $response = new Response('', headers: [
            'Cache-Control' => 'public, max-age=60',
        ]);
        $this->handleResponse($request, $response);

        $this->assertSame([], $response->headers->getCookies());
        $this->assertTrue($response->headers->hasCacheControlDirective('public'));
    }

    public function testSubrequestResponseDoesNotSetLanguageCookie(): void
    {
        $request = new Request();
        $this->handle($request);

        $response = new Response();
        $this->handleResponse($request, $response, HttpKernelInterface::SUB_REQUEST);

        $this->assertSame([], $response->headers->getCookies());
    }

    public function testResponseBeforeLocaleResolutionDoesNotSetLanguageCookie(): void
    {
        $response = new Response();
        $this->handleResponse(new Request(), $response);

        $this->assertSame([], $response->headers->getCookies());
    }

    private function handleResponse(Request $request, Response $response, int $requestType = HttpKernelInterface::MAIN_REQUEST): void
    {
        $this->listener->onKernelResponse(
            new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, $requestType, $response)
        );
    }

    public function testNestedRequestsUseAndRestoreTheirOwnTranslationAndRouterLocale(): void
    {
        $previousDefaultLocale = Locale::getDefault();

        try {
            $translator = new Translator('en');
            $translator->addLoader('array', new ArrayLoader());
            $translator->addResource('array', [
                'Greeting' => 'Hello',
            ], 'en');
            $translator->addResource('array', [
                'Greeting' => 'Hallo',
            ], 'de');
            $translator->addResource('array', [
                'Greeting' => 'Bonjour',
            ], 'fr');

            $context = new RequestContext();
            $router = $this->createStub(RequestContextAwareInterface::class);
            $router->method('getContext')->willReturn($context);

            $dispatcher = new EventDispatcher();
            $dispatcher->addSubscriber(new SymfonyLocaleListener($this->requestStack, 'en', $router));
            $dispatcher->addSubscriber(new LocaleAwareListener([$translator], $this->requestStack));
            $dispatcher->addSubscriber($this->listener);

            $kernel = new HttpKernel($dispatcher, new ControllerResolver(), $this->requestStack);
            $session = $this->createSession('de');
            $main = $this->createRequest($session, true);
            $main->attributes->set('_controller', function () use ($kernel, $translator, $context, $session): Response {
                $this->assertSame('Hallo', $translator->trans('Greeting'));
                $this->assertSame('de', $context->getParameter('_locale'));

                foreach ([
                    [null, 'de', 'Hallo'],
                    ['fr', 'fr', 'Bonjour'],
                    ['xx', 'de', 'Hallo'],
                ] as [$routeLocale, $expectedLocale, $expectedTranslation]) {
                    $subrequest = $this->createRequest($session, true);
                    $subrequest->query->set('lang', 'en');

                    if ($routeLocale !== null) {
                        $subrequest->attributes->set('_locale', $routeLocale);
                    }

                    $subrequest->attributes->set('_controller', function () use ($subrequest, $translator, $context, $expectedLocale): Response {
                        $this->assertSame($expectedLocale, $subrequest->getLocale());
                        $this->assertSame($expectedLocale, $context->getParameter('_locale'));

                        return new Response($translator->trans('Greeting'));
                    });

                    $response = $kernel->handle($subrequest, HttpKernelInterface::SUB_REQUEST);
                    $this->assertSame($expectedTranslation, $response->getContent());
                    $this->assertSame([], $response->headers->getCookies());
                    $this->assertSame('de', $session->get('_locale'));
                    $this->assertSame('Hallo', $translator->trans('Greeting'));
                    $this->assertSame('de', $context->getParameter('_locale'));
                }

                return new Response($translator->trans('Greeting'));
            });

            $response = $kernel->handle($main);
            $this->assertSame('Hallo', $response->getContent());
            $this->assertSame('Hello', $translator->trans('Greeting'));
            $this->assertSame('en', $context->getParameter('_locale'));

            $nextRequest = Request::create('/');
            $nextRequest->attributes->set('_controller', static fn (): Response => new Response($translator->trans('Greeting')));

            $this->assertSame('Hello', $kernel->handle($nextRequest)->getContent());
        } finally {
            Locale::setDefault($previousDefaultLocale);
        }
    }

    public function testListenerRunsBeforeSymfonyLocaleSynchronization(): void
    {
        $this->assertSame(
            [
                KernelEvents::REQUEST => [['onKernelRequest', 17]],
                KernelEvents::RESPONSE => [['onKernelResponse', -10]],
            ],
            LocaleListener::getSubscribedEvents()
        );
    }
}
