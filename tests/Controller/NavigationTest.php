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
        '/settings?key=config_tab_general',
        '/settings?key=config_tab_plugins',
        '/settings/dataset',
        '/settings/sport',
        '/my/equipment/overview',
        '/settings/tags',
        '/glossary/',
        '/dashboard/help',
        '/settings/account',
        '/settings/privacy',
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

        $this->assertSame([], array_diff([...self::WINDOWS, '/dashboard', '/calendar', '/activities', '/analysis', '/logout'], $links), implode("\n", $links));
        $this->assertNotContains('/admin', $links);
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

    public function testAdministratorsReachTheAdministration(): void
    {
        $this->account->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $this->account, 'default');

        $this->assertContains('/admin', $this->linksIn('#navigation'));
    }
}
