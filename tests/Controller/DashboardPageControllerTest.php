<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Dataset\DatasetKey;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Plugin;
use App\Repository\ConfRepository;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class DashboardPageControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    private string $databasePrefix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databasePrefix = (string) self::getContainer()->getParameter('database_prefix.unittest');

        $this->Account = $this->registerUniqueAccount();
    }

    public function testDataBrowserActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/databrowser');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testDataBrowserActionRendersForAuthenticatedUserWithoutLeakingASessionException(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/databrowser');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }

    public function testDataBrowserActionRendersTheTwigTemplate(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/databrowser');

        $this->assertStatusCode(200, $this->Client);

        $content = (string) $this->Client->getResponse()->getContent();

        $this->assertStringContainsString('id="data-browser-calendar"', $content);
        $this->assertStringContainsString('id="data-browser-container"', $content);
        $this->assertStringContainsString('id="calendar-start"', $content);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function windows(): iterable
    {
        yield 'data browser' => ['/databrowser', '#data-browser-container'];
        yield 'general settings' => ['/settings/general', '#config_tab_general'];
        yield 'plugin settings' => ['/settings/plugins', '#config_tab_plugins'];
        yield 'sum chart' => ['/activity-sum?type=month', '.framed-rows'];
        yield 'plugin configuration without id' => ['/settings/plugins/config', '[role="alert"]'];
        yield 'prognosis calculator' => ['/plugin/prognosis/calculator', '#prognosis-calculator'];
        yield 'prognosis trend' => ['/plugin/prognosis/trend', '.framed-rows'];
        yield 'calculations explanation' => ['/plugin/rechenspiele/explanation', '#rechenspiele-calculator'];
        yield 'calculations shape' => ['/plugin/rechenspiele/shape', '.framed-rows'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('windows')]
    public function testWindowsRenderOnePageForDirectRequestsAndOnlyTheContentForAjaxRequests(string $url, string $contentSelector): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(1, substr_count((string) $this->Client->getResponse()->getContent(), '<!DOCTYPE html>'));
        $this->assertCount(1, $page->filter('#headline'));
        $this->assertGreaterThan(0, $page->filter($contentSelector)->count());

        $fragment = $this->Client->xmlHttpRequest('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString('<!DOCTYPE html>', (string) $this->Client->getResponse()->getContent());
        $this->assertCount(0, $fragment->filter('#headline'));
        $this->assertGreaterThan(0, $fragment->filter($contentSelector)->count());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function panelWindows(): iterable
    {
        yield 'prognosis calculator' => ['RunalyzePluginPanel_Prognose', '/plugin/prognosis/calculator'];
        yield 'prognosis trend' => ['RunalyzePluginPanel_Prognose', '/plugin/prognosis/trend'];
        yield 'calculations explanation' => ['RunalyzePluginPanel_Rechenspiele', '/plugin/rechenspiele/explanation'];
        yield 'calculations shape' => ['RunalyzePluginPanel_Rechenspiele', '/plugin/rechenspiele/shape'];
    }

    #[DataProvider('panelWindows')]
    public function testWindowOfAPanelIsNotFoundWhenThePanelIsNotInstalled(string $pluginKey, string $url): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', $url);
        $this->assertStatusCode(200, $this->Client);

        $entityManager = $this->getEntityManager();
        $panel = $entityManager->getRepository(Plugin::class)->findOneBy([
            'account' => $this->Account->getId(),
            'key' => $pluginKey,
        ]);
        $this->assertInstanceOf(Plugin::class, $panel);
        $entityManager->remove($panel);
        $entityManager->flush();

        $this->Client->request('GET', $url);
        $this->assertStatusCode(404, $this->Client);
    }

    public function testPrognosisPanelShowsThePaceInTheUnitOfTheRunningSport(): void
    {
        self::getContainer()->get(ConfRepository::class)->updateOrInsert($this->Account, 'data', 'VO2MAX_FORM', '50');
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/dashboard');

        $this->assertStatusCode(200, $this->Client);
        $paces = $page->filter('.panel-content li .whitespace-nowrap > .text-muted:contains("/")');
        $this->assertNotCount(0, $paces);
        $this->assertMatchesRegularExpression('~^\d:\d\d\x{A0}min/km$~u', $paces->first()->text());
    }

    public function testDataBrowserAndCalendarRenderOnlyActivitiesOfTheAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $entityManager = $this->getEntityManager();
        $account = $entityManager->find(Account::class, $this->Account->getId());
        $this->assertInstanceOf(Account::class, $account);

        $configuration = self::getContainer()->get(ConfRepository::class);
        $configuration->updateOrInsert($account, 'general', 'WEEK_START', '0');
        $configuration->updateOrInsert($account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $configuration->updateOrInsert($account, 'general', 'HEART_RATE_UNIT', 'bpm');

        $this->Client->catchExceptions(false);
        $this->loginClient($this->Client, $account, 'default');

        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');

        $db->beginTransaction();

        try {
            $sport = 'INSERT INTO `' . $this->databasePrefix . 'sport` (`accountid`, `name`, `short`, `distances`, `internal_sport_id`) VALUES (?, ?, 0, 1, ?)';
            $db->executeStatement($sport, [$account->getId(), 'Running', InternalSport::Running->value]);
            $sportId = (int) $db->lastInsertId();
            $db->executeStatement($sport, [$otherAccount->getId(), 'Running', InternalSport::Running->value]);
            $foreignSportId = (int) $db->lastInsertId();

            $training = 'INSERT INTO `' . $this->databasePrefix . 'training` (`accountid`, `sportid`, `time`, `s`, `distance`, `title`, `pulse_avg`, `is_public`) VALUES (?, ?, ?, 3600, ?, ?, ?, ?)';
            $time = strtotime('2025-01-08 12:00:00 UTC');
            $db->executeStatement($training, [$account->getId(), $sportId, $time, 12.34, 'Own run', 145, 1]);
            $activityId = (int) $db->lastInsertId();
            $db->executeStatement($training, [$otherAccount->getId(), $foreignSportId, $time, 98.76, 'Foreign run', 155, 0]);
            $foreignActivityId = (int) $db->lastInsertId();

            $start = strtotime('2025-01-05 UTC');
            $end = strtotime('2025-01-11 23:59:59 UTC');
            $query = '?start=' . $start . '&end=' . $end;

            foreach ([false, true] as $isXmlHttpRequest) {
                $page = $isXmlHttpRequest
                    ? $this->Client->xmlHttpRequest('GET', '/databrowser' . $query)
                    : $this->Client->request('GET', '/databrowser' . $query);
                $this->assertStatusCode(200, $this->Client);
                $this->assertCount(1, $page->filter('#data-browser-container'));
                $this->assertSame(gmdate('Y-m-d', $start), $page->filter('#calendar-start')->attr('value'));
                $this->assertSame(gmdate('Y-m-d', $end), $page->filter('#calendar-end')->attr('value'));
                $this->assertCount(1, $page->filter('#data-browser-container tr.training'));
                $row = $page->filter('#training_' . $activityId);
                $this->assertCount(1, $row);
                $this->assertStringContainsString('Own run', $row->text());
                $this->assertStringContainsString('145', $row->text());
                $this->assertStringContainsString('bpm', $row->text());
                $this->assertCount(0, $page->filter('#training_' . $foreignActivityId));
                $this->assertStringNotContainsString('Foreign run', $page->filter('#data-browser-container')->text());
                $this->assertCount(1, $page->filter('#data-browser-summary tr'));
                $this->assertSame('databrowser' . $query, $page->filter('a[rel="week-link"]')->attr('href'));
            }

            $calendar = $this->Client->request('GET', '/calendar' . $query);
            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(1, $calendar->filter('#data-browser-container #training_' . $activityId));
            $this->assertCount(0, $calendar->filter('#data-browser-container #training_' . $foreignActivityId));

            foreach (['/dashboard', '/'] as $path) {
                $page = $path === '/dashboard'
                    ? $this->Client->request('GET', $path . $query)
                    : $this->Client->xmlHttpRequest('GET', $path . $query);
                $this->assertStatusCode(200, $this->Client);
                $this->assertCount(1, $page->filter('#panels #sports_3'));
                $this->assertCount(0, $page->filter('#statistics-nav a[aria-current=page]'));
                $this->assertCount($path === '/dashboard' ? 1 : 0, $page->filter('#headline'));
            }

            $page = $this->Client->request('GET', '/dashboard' . $query . '&id=' . $activityId);
            $this->assertStatusCode(200, $this->Client);
            $this->assertStringContainsString('Own run', $page->filter('#statistics-inner h1')->text());
            $this->assertStringNotContainsString('Foreign run', $page->filter('#statistics-inner')->text());

            $this->Client->catchExceptions(true);
            $this->Client->request('GET', '/dashboard' . $query . '&id=' . $foreignActivityId);
            $this->assertStatusCode(404, $this->Client);
        } finally {
            $db->rollBack();
        }
    }

    #[DataProvider('athletePageVisibility')]
    public function testDataBrowserAthleteLinkUsesTheAccountsPrivacySetting(bool $isPublic): void
    {
        self::getContainer()->get(ConfRepository::class)->updateOrInsert(
            $this->Account,
            'privacy',
            'TRAINING_LIST_PUBLIC',
            $isPublic ? 'true' : 'false'
        );
        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->request('GET', '/runalyze/databrowser', server: [
            'SCRIPT_NAME' => '/runalyze/index.php',
            'SCRIPT_FILENAME' => '/var/www/public/index.php',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $link = $page->selectLink('Your public athlete page');
        $this->assertCount(1, $link);
        if ($isPublic) {
            $this->assertSame('/runalyze/athlete/' . $this->Account->getUsername(), $link->attr('href'));
        } else {
            $this->assertSame('/runalyze/settings/privacy', $link->attr('href'));
            $this->assertNotContains('window', explode(' ', $link->attr('class') ?? ''));
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function athletePageVisibility(): iterable
    {
        yield 'public profile' => [true];
        yield 'privacy settings link' => [false];
    }

    #[DataProvider('datasetPages')]
    public function testDatasetShareLinksUseThePublicRoute(string $method, string $path): void
    {
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $db);
        $accountId = $this->idOf($this->Account);
        $sportId = 2302;
        $publicId = 2303;
        $privateId = 2304;
        $time = gmmktime(12, 0, 0, 6, 1, 2022);
        // Both DBAL search and legacy dataset rendering must see the committed fixtures.
        $db->transactional(function (Connection $db) use ($accountId, $sportId, $publicId, $privateId, $time): void {
            $db->executeStatement('INSERT INTO ' . $this->databasePrefix . 'sport (id, accountid, name) VALUES (?, ?, ?)', [$sportId, $accountId, 'Running']);
            $dataset = 'INSERT INTO ' . $this->databasePrefix . 'dataset (keyid, accountid, position) VALUES (?, ?, ?)';
            $db->executeStatement($dataset, [DatasetKey::SharedLink->value, $accountId, 1]);
            $db->executeStatement($dataset, [DatasetKey::Setting->value, $accountId, 2]);

            $training = 'INSERT INTO ' . $this->databasePrefix . 'training (id, accountid, sportid, time, s, distance, is_public) VALUES (?, ?, ?, ?, 1800, 5, ?)';
            $db->executeStatement($training, [$publicId, $accountId, $sportId, $time, 1]);
            $db->executeStatement($training, [$privateId, $accountId, $sportId, $time, 0]);
        });

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $base = 'https://example.test/runalyze';
            $page = $this->Client->request($method, $base . $path . '?start=' . ($time - 86400) . '&end=' . ($time + 86400), [
                'resultsPerPage' => 10,
                'page' => 1,
            ], server: [
                'SCRIPT_NAME' => '/runalyze/index.php',
                'SCRIPT_FILENAME' => '/var/www/public/index.php',
                'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            ]);

            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(1, $page->filter('[data-action="privacy"][data-activityid="' . $publicId . '"]'));
            $this->assertCount(1, $page->filter('[data-action="privacy"][data-activityid="' . $privateId . '"]'));
            $publicUrl = $base . '/shared/' . base_convert((string) $publicId, 10, 35);
            $privateUrl = $base . '/shared/' . base_convert((string) $privateId, 10, 35);
            $this->assertCount(2, $page->filter('a[href="' . $publicUrl . '"][target="_blank"]'));
            $publicMenuLink = $page->filter('details[data-runalyze-menu] > ul[data-runalyze-menu-content] a[href="' . $publicUrl . '"][target="_blank"]');
            $this->assertCount(1, $publicMenuLink);
            $this->assertNull($publicMenuLink->attr('onclick'));
            $this->assertCount(0, $page->filter('a[href="' . $privateUrl . '"]'));
        } finally {
            $db->transactional(function (Connection $db) use ($accountId, $sportId, $publicId, $privateId): void {
                $db->executeStatement('DELETE FROM ' . $this->databasePrefix . 'training WHERE accountid = ? AND id IN (?, ?)', [$accountId, $publicId, $privateId]);
                $db->executeStatement('DELETE FROM ' . $this->databasePrefix . 'dataset WHERE accountid = ? AND keyid IN (?, ?)', [$accountId, DatasetKey::SharedLink->value, DatasetKey::Setting->value]);
                $db->executeStatement('DELETE FROM ' . $this->databasePrefix . 'sport WHERE accountid = ? AND id = ?', [$accountId, $sportId]);
            });
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function datasetPages(): iterable
    {
        yield 'activity browser' => ['GET', '/databrowser'];
        yield 'calendar' => ['GET', '/calendar'];
        yield 'search results' => ['POST', '/search'];
    }

    public function testRetiredPngExportRouteIsNotAvailable(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/call/savePng.php');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testRetiredActivityMatcherRouteReturnsNotFound(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        foreach (['GET', 'POST'] as $method) {
            $this->Client->request($method, '/_internal/activity/matcher');

            $this->assertStatusCode(404, $this->Client);
        }
    }

    public function testWindowSearchActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/search');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testWindowSearchActionRendersTheSearchFormForAuthenticatedUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/search');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'Search for activities',
            (string) $this->Client->getResponse()
                ->getContent()
        );

        $form = $this->Client->getCrawler()->filter('#search');
        $this->assertStringStartsWith('Sport', $form->filter('label[for="sportid"]')->text());
        $this->assertCount(1, $form->filter('[data-runalyze-select-all="sportid"]'));
        $this->assertCount(1, $form->filter('[data-runalyze-select-none="sportid"]'));
        $this->assertCount(1, $form->filter('[data-runalyze-select-all]'));
        $this->assertStringContainsString('multi editor is limited', (string) $form->filter('label[for="send-to-multi-editor"] + button[data-runalyze-tooltip]')->attr('title'));
    }

    public function testWindowsPlotSumDataActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/activity-sum');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testWindowsPlotSumDataActionRendersForAuthenticatedUserWithoutLeakingASessionException(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/activity-sum');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Monthly chart:', $page->filter('header h1')->text());
        $this->assertGreaterThan(0, $page->filter('details a[aria-current="true"][href^="/activity-sum?type=month&y=last12months"]')->count());
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }
}
