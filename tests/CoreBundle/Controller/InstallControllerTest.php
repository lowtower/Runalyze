<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Symfony\Component\HttpFoundation\Response;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class InstallControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (self::getContainer()->getParameter('app.update_disabled') !== 'no') {
            self::markTestSkipped('The /install routes are disabled (app.update_disabled != "no") in this environment.');
        }
    }

    public function testInstallRoutesAreReachableInTheTestEnvironment(): void
    {
        $this->Client->request('GET', '/install/finish');

        $this->assertNotSame(Response::HTTP_NOT_FOUND, $this->Client->getResponse()->getStatusCode());
    }

    public function testInstallActionRedirectsToFinishWhenInstallationWasAlreadySuccessful(): void
    {
        $this->createSessionWithAttributes([
            'installer/successful' => true,
        ]);

        $this->Client->request('GET', '/install');

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/install/finish', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testInstallActionIsNotReachableWhenApplicationIsAlreadyInstalled(): void
    {
        $this->Client->request('GET', '/install');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testStartActionIsBlockedEvenWhenAllAccountsArePendingActivation(): void
    {
        $this->createSessionWithAttributes([
            'installer/possible' => true,
        ]);

        $this->getDefaultAccount()->setNewActivationHash();
        $this->getEmptyAccount()->setNewActivationHash();
        $this->getEntityManager()->flush();

        $this->Client->request('POST', '/install/start');
        $this->assertStatusCode(404, $this->Client);
    }

    public function testStartActionRedirectsToInstallWhenInstallationIsNotYetKnownToBePossible(): void
    {
        $this->Client->request('GET', '/install/start');

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/install', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testStartActionRedirectsToInstallWhenInstallationWasPreviouslyDeterminedNotPossible(): void
    {
        $this->createSessionWithAttributes([
            'installer/possible' => false,
        ]);

        $this->Client->request('GET', '/install/start');

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/install', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testStartActionRedirectsToInstallWhenOnlySuccessfulFlagIsSet(): void
    {
        $this->createSessionWithAttributes([
            'installer/successful' => true,
        ]);

        $this->Client->request('GET', '/install/start');

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/install', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testStartActionRedirectsToFinishWhenInstallationWasAlreadySuccessful(): void
    {
        $this->createSessionWithAttributes([
            'installer/possible' => true,
            'installer/successful' => true,
        ]);

        $this->Client->request('GET', '/install/start');

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/install/finish', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testStartActionIsNotReachableWhenApplicationIsAlreadyInstalled(): void
    {
        $this->createSessionWithAttributes([
            'installer/possible' => true,
        ]);

        $this->Client->request('GET', '/install/start');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testFinishActionRedirectsToInstallWhenInstallationWasNotYetSuccessful(): void
    {
        $this->Client->request('GET', '/install/finish');

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/install', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testFinishActionShowsOutputWhenInstallationWasSuccessful(): void
    {
        $this->createSessionWithAttributes([
            'installer/successful' => true,
            'installer/output' => 'some recorded installer output',
        ]);

        $page = $this->Client->request('GET', '/install/finish');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('some recorded installer output', (string) $this->Client->getResponse()->getContent());
        $this->assertCount(1, $page->filter('link[rel="stylesheet"][href^="/build/installer-"][href$=".css"]'));
        $this->assertCount(0, $page->filter('link[href*="runalyze-installer.css"]'));
        $this->assertCount(0, $page->filter('script'));
    }

    public function testFinishActionIsShownWithoutOutputWhenNoOutputWasRecorded(): void
    {
        $this->createSessionWithAttributes([
            'installer/successful' => true,
        ]);

        $this->Client->request('GET', '/install/finish');

        $this->assertStatusCode(200, $this->Client);
    }
}
