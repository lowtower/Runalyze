<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Model\Account\UserRole;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class UpdateControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (self::getContainer()->getParameter('app.update_disabled') !== 'no') {
            self::markTestSkipped('The /update routes are disabled (app.update_disabled != "no") in this environment.');
        }
    }

    public function testGuestCannotAccessUpdates(): void
    {
        $this->Client->request('GET', '/update');
        $this->assertStatusCode(302, $this->Client);
        $this->assertStringEndsWith('/login', (string) $this->Client->getResponse()->headers->get('Location'));

        $this->Client->request('POST', '/update/start');
        $this->assertStatusCode(302, $this->Client);
        $this->assertStringEndsWith('/login', (string) $this->Client->getResponse()->headers->get('Location'));
    }

    public function testRegularUserCannotAccessUpdates(): void
    {
        $this->loginClient($this->Client, $this->getDefaultAccount(), 'default');

        $this->Client->request('GET', '/update');
        $this->assertStatusCode(403, $this->Client);

        $this->Client->request('POST', '/update/start');
        $this->assertStatusCode(403, $this->Client);
    }

    public function testAdministratorCanViewUpdateStatus(): void
    {
        $this->loginAsAdmin();
        $page = $this->Client->request('GET', '/update');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('a[href="/admin/system"]'));
        $this->assertCount(1, $page->filter('link[rel="stylesheet"][href^="/build/installer-"][href$=".css"]'));
        $this->assertCount(0, $page->filter('link[href*="runalyze-installer.css"]'));
        $this->assertCount(0, $page->filter('script'));
    }

    public function testUpdateActionUsesInstallerStylesheetBelowWebRoot(): void
    {
        $this->loginAsAdmin();
        $page = $this->Client->request('GET', '/runalyze/update', server: [
            'SCRIPT_NAME' => '/runalyze/index.php',
            'SCRIPT_FILENAME' => '/var/www/public/index.php',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('link[rel="stylesheet"][href^="/runalyze/build/installer-"][href$=".css"]'));
        $this->assertCount(0, $page->filter('link[href*="runalyze-installer.css"]'));
        $this->assertCount(0, $page->filter('script'));
    }

    public function testUpdateActionRendersRealMigrationCommandOutput(): void
    {
        $this->loginAsAdmin();
        $this->Client->request('GET', '/update');

        $this->assertStatusCode(200, $this->Client);

        $content = (string) $this->Client->getResponse()
            ->getContent();
        $this->assertTrue(
            str_contains($content, 'Already at latest version')
                || str_contains($content, 'New migrations')
                || str_contains($content, 'metadata storage is not up to date'),
            'Expected either a real migration status table or the known metadata-storage error to appear in the response.'
        );
    }

    public function testUpdateActionSucceedsEvenWhenShellVerbosityWasLeftQuietByAnEarlierCommand(): void
    {
        $this->loginAsAdmin();
        $verbosity = $_ENV['SHELL_VERBOSITY'] ?? null;
        $_ENV['SHELL_VERBOSITY'] = '-1';

        try {
            $this->Client->request('GET', '/update');

            $this->assertStatusCode(200, $this->Client);
            $content = (string) $this->Client->getResponse()->getContent();
            $this->assertStringContainsString('doctrine:migrations:status', $content);
            $this->assertSame('-1', $_ENV['SHELL_VERBOSITY']);
        } finally {
            if ($verbosity === null) {
                unset($_ENV['SHELL_VERBOSITY']);
            } else {
                $_ENV['SHELL_VERBOSITY'] = $verbosity;
            }
        }
    }

    public function testAdministratorNeedsAValidCsrfTokenToStartAnUpdate(): void
    {
        $this->loginAsAdmin();

        $this->Client->request('GET', '/update/start');
        $this->assertStatusCode(405, $this->Client);

        $this->Client->request('POST', '/update/start', [
            '_token' => 'invalid',
        ]);
        $this->assertStatusCode(403, $this->Client);
    }

    private function loginAsAdmin(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::ROLE_ADMIN);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
    }
}
