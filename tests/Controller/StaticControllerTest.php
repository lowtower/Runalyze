<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class StaticControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->getDefaultAccount();
    }

    public function testDashboardHelpActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/dashboard/help');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testDashboardHelpActionIsAccessibleForLoggedInUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->request('GET', '/dashboard/help');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('a[href="https://github.com/lowtower/Runalyze/blob/develop/LICENSING.md"]'));
        $this->assertCount(1, $page->filter('a[href="/build/third-party-licenses.json"]'));
        $this->assertCount(1, $page->filter('a[href="/build/third-party-notices.json"]'));
        $this->assertCount(1, $page->filter('a[href="https://github.com/lowtower/Runalyze/blob/develop/docs/licensing/components.md#python-poster-dependencies"]'));
        $this->assertStringContainsString('symfony/framework-bundle', $page->text());
        $this->assertStringContainsString('echarts', $page->text());
        $this->assertStringContainsString('@fortawesome/fontawesome-free', $page->text());
        $this->assertStringContainsString('Material Symbols Rounded', $page->text());
        $this->assertStringContainsString('Apache-2.0', $page->text());
        $this->assertStringNotContainsString('@tabler/icons', $page->text());
        $this->assertStringNotContainsString('Icons8 Font', $page->text());
        $this->assertStringNotContainsString('Forecast Font', $page->text());
        $this->assertStringNotContainsString('phpFastCache', $page->text());
        $this->assertCount(0, $page->filter('a[href*="runalyze.com"]'));
    }

    public function testDashboardHelpCalculationsActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/dashboard/help-calculations');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testDashboardHelpCalculationsActionIsAccessibleForLoggedInUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/dashboard/help-calculations');

        $this->assertStatusCode(200, $this->Client);
    }
}
