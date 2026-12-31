<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Account\UserRole;
use App\Entity\Account;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('requiresKernel')]
#[Group('requiresClient')]
final class NavigationTest extends AbstractFixturesAwareWebTestCase
{
    private const array WINDOWS = [
        '/my/search',
        '/my/tools',
        '/my/tools/trend-analysis',
        '/my/tools/anova',
        '/my/tools/vo2max-analysis',
        '/my/tools/tables',
        '/my/tools/poster',
        '/my/equipment/overview',
        '/glossary/',
        '/dashboard/help',
        '/settings/account',
        '/settings/privacy',
    ];

    private const array CONFIGURATION_PAGES = [
        '/settings/general',
        '/settings/plugins',
        '/settings/dataset',
        '/settings/sport',
        '/settings/tags',
    ];

    private const array ADDITIONS = [
        '/activity/new',
        '/my/equipment/overview?key=config_tab_equipment',
        '/my/body-values/add',
    ];

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->getDefaultAccount();
        $this->loginClient($this->Client, $this->account, 'default');
    }

    /**
     * @return list<?string>
     */
    private function linksIn(string $selector): array
    {
        return $this->Client->request('GET', '/dashboard')
            ->filter($selector . ' a')
            ->each(static fn ($link): ?string => $link->attr('href'));
    }

    public function testEveryPageIsReachable(): void
    {
        $links = $this->linksIn('#navigation');

        $this->assertSame([], array_diff([...self::WINDOWS, ...self::CONFIGURATION_PAGES, '/dashboard', '/calendar', '/activities', '/analysis', '/logout'], $links), implode("\n", $links));
        $this->assertNotContains('/admin', $links);
    }

    public function testTheLogoSuitsTheBackground(): void
    {
        $page = $this->Client->request('GET', '/dashboard');

        $this->assertSame('/assets/images/runalyze-logo-dark.svg', $page->filter('#navigation .logo img')->attr('src'));
        $this->assertSame('/assets/images/runalyze-logo.svg', $page->filter('#headline .logo img')->attr('src'));
    }

    public function testAllIconsExist(): void
    {
        $public = dirname(__DIR__, 2) . '/public';
        $page = $this->Client->request('GET', '/dashboard');
        $icons = $page->filter('link[rel="icon"], link[rel="apple-touch-icon"]')->each(static fn ($link): string => $public . $link->attr('href'));

        $this->assertCount(3, $icons);

        $manifest = $public . $page->filter('link[rel="manifest"]')->attr('href');
        $content = json_decode((string) file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);

        foreach ([...$icons, ...array_map(static fn (string $icon): string => dirname($manifest) . '/' . $icon, array_column($content['icons'], 'src'))] as $icon) {
            $this->assertFileExists($icon);
        }
    }

    public function testNewDataCanBeAddedFromTheHeaderAndTheBottomNavigation(): void
    {
        foreach (['#headline', 'nav.fixed'] as $selector) {
            $this->assertSame([], array_diff([...self::ADDITIONS, '/activity/upload'], $this->linksIn($selector)));
        }
    }

    public function testTheCurrentPageIsMarked(): void
    {
        foreach (['/dashboard', '/calendar', '/activities', '/analysis'] as $path) {
            $page = $this->Client->request('GET', $path);

            $this->assertSame([$path], $page->filter('#navigation [aria-current="page"]')->extract(['href']));
        }

        $page = $this->Client->request('GET', '/my/search');

        $this->assertCount(0, $page->filter('[aria-current="page"]'));
    }

    public function testConfigurationPagesAreMarkedAsTheCurrentPage(): void
    {
        foreach (self::CONFIGURATION_PAGES as $path) {
            $page = $this->Client->request('GET', $path);

            $this->assertSame(
                [$path],
                $page->filter('#navigation details[open] [aria-current="page"]:not(.window)')->extract(['href'])
            );
            $this->assertCount(1, $page->filter('main#page [data-runalyze-dashboard-url="/dashboard"]'));
        }

        foreach ([
            '/settings' => '/settings/general',
            '/settings?key=config_tab_general' => '/settings/general',
            '/settings?key=config_tab_plugins' => '/settings/plugins',
            '/settings/sport/add/custom' => '/settings/sport',
        ] as $path => $expected) {
            $page = $this->Client->request('GET', $path);
            $this->assertSame([$expected], $page->filter('#navigation details[open] [aria-current="page"]')->extract(['href']));
        }
    }

    public function testAdministratorsReachTheAdministration(): void
    {
        $this->account->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $this->account, 'default');

        $this->assertContains('/admin', $this->linksIn('#navigation'));
    }
}
