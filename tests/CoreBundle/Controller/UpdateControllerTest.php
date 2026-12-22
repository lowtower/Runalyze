<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Bundle\CoreBundle\Tests\Environment\QuietShellVerbosityTrait;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class UpdateControllerTest extends AbstractFixturesAwareWebTestCase
{
    use QuietShellVerbosityTrait;

    protected function setUp(): void
    {
        parent::setUp();

        if (self::getContainer()->getParameter('app.update_disabled') !== 'no') {
            self::markTestSkipped('The /update routes are disabled (app.update_disabled != "no") in this environment.');
        }
    }

    public function testUpdateActionIsReachableWithoutBeingLoggedIn(): void
    {
        $page = $this->Client->request('GET', '/update');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('link[rel="stylesheet"][href^="/build/installer-"][href$=".css"]'));
        $this->assertCount(0, $page->filter('link[href*="runalyze-installer.css"]'));
        $this->assertCount(0, $page->filter('script'));
    }

    public function testUpdateActionUsesInstallerStylesheetBelowWebRoot(): void
    {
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
        $this->poisonShellVerbosityAsQuiet();

        $this->Client->request('GET', '/update');

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()
            ->getContent();
        $this->assertStringContainsString('doctrine:migrations:status', $content);
    }
}
