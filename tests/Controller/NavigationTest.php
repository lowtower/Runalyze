<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Account\UserRole;
use App\Component\Tool\Poster\Availability;
use App\Entity\Account;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Filesystem\Filesystem;

#[Group('requiresKernel')]
#[Group('requiresClient')]
final class NavigationTest extends AbstractFixturesAwareWebTestCase
{
    private const array WINDOWS = [
        '/glossary/',
        '/dashboard/help',
    ];

    private const array TOOL_PAGES = [
        '/tools/trend-analysis',
        '/tools/anova',
        '/tools/vo2max-analysis',
        '/tools/tables',
        '/tools/poster',
        '/tools/backup',
        '/tools/backup-import',
        '/tools/cleanup',
    ];

    private const array CONFIGURATION_PAGES = [
        '/settings/general',
        '/settings/plugins',
        '/settings/dataset',
        '/settings/sport',
        '/settings/tags',
        '/settings/equipment',
        '/settings/account',
        '/settings/privacy',
    ];

    private const array ADDITIONS = [
        '/activity/new',
        '/settings/equipment',
        '/body-values/add',
    ];

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->getDefaultAccount();
        $this->loginClient($this->Client, $this->account, 'default');
    }

    private function replacePosterAvailability(string $path): void
    {
        $this->Client->disableReboot();
        self::getContainer()->set(Availability::class, new Availability($path, $path));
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
        $this->replacePosterAvailability(__FILE__);
        $links = $this->linksIn('#navigation');

        $this->assertSame([], array_diff([...self::WINDOWS, ...self::TOOL_PAGES, ...self::CONFIGURATION_PAGES, '/dashboard', '/calendar', '/activities', '/search', '/logout'], $links), implode("\n", $links));
        $this->assertNotContains('/admin', $links);
    }

    public function testTheGlossaryAndHelpOpenInMain(): void
    {
        $page = $this->Client->request('GET', '/glossary/training-effect');
        $this->assertCount(1, $page->filter('#main .glossary h2')->first());
        $this->assertCount(1, $page->filter('#panels'));

        $page = $this->Client->request('GET', '/dashboard/help');
        $this->assertCount(1, $page->filter('#main h1')->first());
        $this->assertCount(1, $page->filter('#panels'));
    }

    public function testTheLogoSuitsTheBackground(): void
    {
        $page = $this->Client->request('GET', '/dashboard');

        $this->assertSame(['curves', 'runalyze', 'next'], $page->filter('#navigation .logo use')->each(
            static fn ($part): string => str_replace('/assets/images/runalyze-logo-dark.svg#', '', (string) $part->attr('href'))
        ));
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

    public function testMobileNavigationUsesOneNativeDialogAndOneSidebar(): void
    {
        $page = $this->Client->request('GET', '/dashboard');

        $this->assertCount(1, $page->filter('aside#navigation'));
        $this->assertCount(1, $page->filter('dialog#navigation-dialog:not([open])'));
        $this->assertCount(1, $page->filter('button[data-runalyze-navigation-open][aria-controls="navigation-dialog"][aria-expanded="false"]'));
        $this->assertCount(0, $page->filter('[data-bs-toggle="offcanvas"], [data-bs-dismiss="offcanvas"]'));
    }

    public function testTheCurrentPageIsMarked(): void
    {
        foreach (['/dashboard', '/calendar', '/activities', '/search'] as $path) {
            $page = $this->Client->request('GET', $path);

            $this->assertSame([$path], $page->filter('#navigation [aria-current="page"]')->extract(['href']));
        }
    }

    public function testTheStatisticsAreEntriesOfTheAnalysis(): void
    {
        $links = $this->linksIn('#navigation #statistics-nav');
        $this->assertGreaterThan(9, count($links));

        $last = (string) array_last($links);

        foreach ([['/analysis', $links[0]], [$last, $last]] as [$path, $current]) {
            $page = $this->Client->request('GET', $path);

            $this->assertSame([$current], $page->filter('#statistics-nav[open] [aria-current="page"]')->extract(['href']));
            $this->assertCount(0, $page->filter('#main nav'));
        }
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
            '/settings/general' => '/settings/general',
            '/settings/plugins' => '/settings/plugins',
            '/settings/sport/add/custom' => '/settings/sport',
            '/settings/equipment/category/add' => '/settings/equipment',
            '/settings/equipment' => '/settings/equipment',
        ] as $path => $expected) {
            $page = $this->Client->request('GET', $path);
            $this->assertSame([$expected], $page->filter('#navigation details[open] [aria-current="page"]')->extract(['href']));
        }
    }

    public function testToolsUseNativeNavigationAndDashboardPanels(): void
    {
        $this->replacePosterAvailability(__FILE__);
        new Filesystem()->mkdir(self::getContainer()->getParameter('app.data_directory') . '/backup-tool/backup');
        foreach ([
            ...array_combine(self::TOOL_PAGES, self::TOOL_PAGES),
            '/tools/tables/vo2max-pace' => '/tools/tables',
            '/tools/tables/vo2max' => '/tools/tables',
            '/tools/tables/general-pace' => '/tools/tables',
        ] as $path => $active) {
            $page = $this->Client->request('GET', $path);

            $this->assertStatusCode(200, $this->Client);
            $this->assertSame([$active], $page->filter('#navigation details[open] [aria-current="page"]:not(.window)')->extract(['href']));
            $this->assertCount(1, $page->filter('main#page #main #tools-page'));
            $this->assertCount(1, $page->filter('#panels > .panel')->first());
            $this->assertCount(0, $page->filter('#panels template[data-runalyze-command]'));
        }
    }

    public function testTheMenuShowsAllToolsBelowTheirHeadings(): void
    {
        $this->replacePosterAvailability(__FILE__);
        $sections = $this->Client->request('GET', '/activity/multi-editor')->filter('#navigation details[open] [role="group"]');

        $this->assertSame(['Analysis', 'Gimmick', 'Others'], $sections->extract(['aria-label']));
        $this->assertSame([
            '/tools/trend-analysis', '/tools/anova', '/tools/vo2max-analysis', '/tools/tables',
            '/tools/poster',
            '/tools/backup', '/tools/backup-import', '/tools/cleanup', '/activity/multi-editor',
        ], $sections->filter('a')->extract(['href']));
        $this->assertSame(['/activity/multi-editor'], $sections->filter('[aria-current="page"]')->extract(['href']));
    }

    public function testThePosterIsOnlyInTheMenuIfItCanBeCreated(): void
    {
        $this->replacePosterAvailability('/missing');

        $tools = $this->Client->request('GET', '/tools/tables')->filter('#navigation details[open] [role="group"]');

        $this->assertSame(['Analysis', 'Others'], $tools->extract(['aria-label']));
    }

    #[TestWith(['/dashboard'])]
    #[TestWith(['/calendar'])]
    #[TestWith(['/activities'])]
    #[TestWith(['/activity-sum'])]
    #[TestWith(['/analysis'])]
    #[TestWith(['/search'])]
    #[TestWith(['/tools/tables'])]
    #[TestWith(['/activity/new'])]
    #[TestWith(['/settings/general'])]
    #[TestWith(['/dashboard/help'])]
    #[TestWith(['/glossary/'])]
    #[TestWith(['/notifications'])]
    public function testPagesHaveOneTitleAndThePanelsNextToIt(string $path): void
    {
        $page = $this->Client->request('GET', $path);

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('main#page #main h1'));
        $this->assertCount(1, $page->filter('main#page #main + #panels'));
    }

    public function testCollapsedPanelsAreRememberedInACookie(): void
    {
        $page = $this->Client->request('GET', '/calendar');
        $this->assertCount(0, $page->filter('[data-panels-collapsed]'));
        $this->assertSame('true', $page->filter('button[aria-controls="panels"]')->attr('aria-expanded'));

        $this->Client->getCookieJar()->set(new Cookie('panels', 'collapsed'));

        $page = $this->Client->request('GET', '/calendar');
        $this->assertCount(1, $page->filter('[data-panels-collapsed] > #panels'));
        $this->assertSame('false', $page->filter('button[aria-controls="panels"]')->attr('aria-expanded'));
    }

    public function testFullSettingsPagesUseTheDashboardPanels(): void
    {
        $dashboard = $this->Client->request('GET', '/dashboard');
        $panels = $dashboard->filter('#panels > .panel')->extract(['id']);
        $this->assertNotEmpty($panels);

        foreach ([
            ...self::CONFIGURATION_PAGES,
            '/settings/password',
            '/settings/mail',
            '/settings/account/delete',
            '/settings/api-tokens',
            '/settings/two-factor',
        ] as $path) {
            $page = $this->Client->request('GET', $path);

            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(1, $page->filter('main#page #main[data-runalyze-dashboard-url="/dashboard"]'));
            $this->assertCount(0, $page->filter('main#page #panels > template'), $path);
            $this->assertSame($panels, $page->filter('main#page #panels > .panel')->extract(['id']), $path);
        }

        $fragment = $this->Client->xmlHttpRequest('GET', '/settings/general');
        $this->assertCount(0, $fragment->filter('#main, #panels'));
        $panelFragment = $this->Client->xmlHttpRequest('GET', '/_internal/plugin/all-panels');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($panels, $panelFragment->filter('.panel')->extract(['id']));
    }

    public function testAdministratorsReachTheAdministration(): void
    {
        $this->account->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $this->account, 'default');

        $this->assertContains('/admin', $this->linksIn('#navigation'));
    }
}
