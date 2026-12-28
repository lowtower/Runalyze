<?php

declare(strict_types=1);

namespace App\Tests\Config;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Asset\Packages;
use Symfony\Component\DependencyInjection\Config\ContainerParametersResource;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use Symfony\Component\Routing\RouterInterface;

#[Group('requiresKernel')]
final class FrameworkConfigurationTest extends KernelTestCase
{
    public function testDefaultLocaleIsTheConfiguredLocaleOfTheApplication(): void
    {
        $previousLocale = $_ENV['LOCALE'];
        $_ENV['LOCALE'] = 'de';

        try {
            self::bootKernel();

            $this->assertSame('de', self::getContainer()->getParameter('kernel.default_locale'));
        } finally {
            $_ENV['LOCALE'] = $previousLocale;
        }
    }

    public function testSessionKeepsOnlyExplicitlySavedChangesOfObjects(): void
    {
        $sessionFactory = self::getContainer()->get('session.factory');
        $this->assertInstanceOf(SessionFactoryInterface::class, $sessionFactory);
        $session = $sessionFactory->createSession();
        $value = new \ArrayObject(['saved']);
        $session->set('value', $value);
        $value->append('not saved');
        $session->save();

        $nextSession = $sessionFactory->createSession();
        $nextSession->setId($session->getId());

        $this->assertEquals(new \ArrayObject(['saved']), $nextSession->get('value'));
    }

    #[TestWith(['build/application.css', '#^/build/application-[\w-]+\.css$#'])]
    #[TestWith(['favicon.ico', '#^/favicon\.ico$#'])]
    public function testAssetUrlsUseTheHashedNamesOfTheBuildManifest(string $path, string $expectedUrl): void
    {
        $requestStack = self::getContainer()->get(RequestStack::class);
        $requestStack->push(Request::create('/'));

        $url = self::getContainer()->get(Packages::class)->getUrl($path);

        $this->assertMatchesRegularExpression($expectedUrl, $url);
    }

    #[TestWith(['submit'])]
    #[TestWith(['authenticate'])]
    #[TestWith(['logout'])]
    #[TestWith(['switch_user'])]
    public function testCsrfTokensOfFormsAndAuthenticationDoNotNeedASession(string $tokenId): void
    {
        $requestStack = self::getContainer()->get(RequestStack::class);
        $requestStack->push(Request::create('/'));

        $token = self::getContainer()->get('security.csrf.token_manager')->getToken($tokenId);

        $this->assertSame('csrf-token', $token->getValue());
    }

    public function testCachedRoutesDoNotContainTheSettingForWebUpdates(): void
    {
        $router = self::getContainer()->get(RouterInterface::class);

        $parametersInRoutes = [];
        foreach ($router->getRouteCollection()->getResources() as $resource) {
            if ($resource instanceof ContainerParametersResource) {
                $parametersInRoutes += $resource->getParameters();
            }
        }

        $this->assertArrayNotHasKey('app.update_disabled', $parametersInRoutes);
    }
}
