<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Dataset\DatasetKey;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Plugin;
use App\Entity\Sport;
use App\Repository\ConfRepository;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class CallControllerTest extends AbstractFixturesAwareWebTestCase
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
        $this->assertStringContainsString('zebra-style', $content);
        $this->assertStringContainsString('id="calendar-start"', $content);
        $this->assertStringContainsString('id="direct-timerange"', $content);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function windows(): iterable
    {
        yield 'data browser' => ['/databrowser', '#data-browser-container'];
        yield 'general settings' => ['/settings/general', '#config_tab_general'];
        yield 'plugin settings' => ['/settings/plugins', '#config_tab_plugins'];
        yield 'sum chart' => ['/my/activity-sum?type=month', '.panel-content'];
        yield 'plugin configuration without id' => ['/settings/plugins/config', '.ui [role="alert"]'];
        yield 'prognosis calculator' => ['/plugin/prognosis/calculator', '#prognosis-calculator'];
        yield 'prognosis trend' => ['/plugin/prognosis/trend', '.panel-content'];
        yield 'calculations explanation' => ['/plugin/rechenspiele/explanation', '#rechenspiele-calculator'];
        yield 'calculations shape' => ['/plugin/rechenspiele/shape', '.panel-content'];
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
                $this->assertCount(1, $page->filter('#data-browser-container tr.no-zebra'));
                $this->assertSame('databrowser' . $query, $page->filter('.panel-heading h1 a[rel="week-link"]')->attr('href'));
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
                $this->assertCount(0, $page->filter('#statistics-nav'));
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
        $link = $page->filter('.panel-menu a')->reduce(static fn ($link): bool => $link->filter('i.fa-address-card')->count() === 1);
        $this->assertCount(1, $link);
        if ($isPublic) {
            $this->assertSame('/runalyze/athlete/' . $this->Account->getUsername(), $link->attr('href'));
            $this->assertSame('_blank', $link->attr('target'));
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
            $publicMenuLink = $page->filter('.inline-menu a[href="' . $publicUrl . '"][data-runalyze-stop-propagation][target="_blank"]');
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

    public function testWindowConfigActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/settings');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testWindowConfigActionRendersTheConfigTabsForAuthenticatedUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/settings');

        $this->assertStatusCode(200, $this->Client);

        $content = (string) $this->Client->getResponse()->getContent();

        $this->assertStringNotContainsString('<template data-runalyze-command="reset-overlay-classes"></template>', $content);
        $this->assertStringNotContainsString('Runalyze.Overlay.removeClasses();', $content);
        $this->assertStringContainsString('id="headline"', $content);
        $page = new Crawler($content);
        $form = $page->filter('main#page [data-runalyze-dashboard-url="/dashboard"] form#config_tab_general');
        $this->assertCount(1, $form);
        $this->assertSame('/settings/general', $form->attr('action'));
        $this->assertSame('post', $form->attr('method'));
        $this->assertCount(0, $page->filter('form#config_tab_general.ajax'));
        $this->assertCount(1, $form->filter('input[name="configTabKey"][value="config_tab_general"]'));
        $this->assertCount(1, $form->filter('input[name="_token"]'));
        $this->assertCount(1, $form->filter('button[name="submit"][type="submit"]'));
        $this->assertCount(7, $form->filter('legend[data-runalyze-fieldset-exclusive]'));
        $this->assertCount(6, $form->filter('fieldset.collapsed'));
        $this->assertCount(1, $form->filter('legend button[aria-expanded="true"]'));
        $this->assertSame(array_map(static fn (int $index): string => '_legend_' . $index, range(0, 6)), $form->filter('fieldset')->each(
            static fn (Crawler $fieldset): ?string => $fieldset->attr('id')
        ));
        $this->assertCount(1, $form->filter('input[name="TRAINING_MAP_SHOW_FIRST_sent"][value="true"]'));
        $this->assertCount(0, $page->filter('#submit-info'));

        $fragment = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_general');
        $this->assertCount(1, $fragment->filter('form#config_tab_general.ajax.no-automatic-reload'));
        $this->assertCount(1, $fragment->filter('template[data-runalyze-command="reset-overlay-classes"]'));
        $this->assertCount(0, $fragment->filter('[data-runalyze-dashboard-url]'));
    }

    public function testGeneralSettingsCanBeSavedOnThePageWithoutOverlayCommands(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/settings/general');
        $token = (string) $page->filter('form#config_tab_general input[name="_token"]')->attr('value');
        $this->assertNotSame('', $token);
        $page = $this->Client->request('POST', '/settings/general?key=config_tab_plugins', [
            '_token' => $token,
            'WEEK_START' => '0',
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
            'DB_DISPLAY_MODE' => 'month',
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('main#page #submit-info'));
        $this->assertCount(1, $page->filter('main#page #settings-messages .d-alert-warning'));
        $this->assertCount(0, $page->filter('#main template[data-runalyze-command]'));
        $this->assertCount(1, $page->filter('#panels > template[data-runalyze-command="reload-plugins"]'));
        $this->assertSame('0', $page->filter('select[name="WEEK_START"] option[selected]')->attr('value'));
        $this->assertSame('imperial', $page->filter('select[name="DISTANCE_UNIT_SYSTEM"] option[selected]')->attr('value'));
        $this->assertSame('month', $page->filter('select[name="DB_DISPLAY_MODE"] option[selected]')->attr('value'));

        $page = $this->Client->request('GET', '/settings/general');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('0', $page->filter('select[name="WEEK_START"] option[selected]')->attr('value'));
        $this->assertSame('imperial', $page->filter('select[name="DISTANCE_UNIT_SYSTEM"] option[selected]')->attr('value'));
        $this->assertSame('month', $page->filter('select[name="DB_DISPLAY_MODE"] option[selected]')->attr('value'));
        $this->assertCount(0, $page->filter('#submit-info'));
    }

    public function testChangedGeneralSettingsResetOnlyTheCachedValuesOfTheAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->getEntityManager()->find(Account::class, $this->Account->getId());
        $this->assertInstanceOf(Account::class, $account);
        $this->Account = $account;

        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $repository->updateOrInsert($account, 'data-browser', 'DB_DISPLAY_MODE', 'week');
        $repository->updateOrInsert($account, 'activity-view', 'ELEVATION_TRESHOLD', '3');
        $repository->updateOrInsert($account, 'vo2max', 'VO2MAX_DAYS', '30');
        $repository->updateOrInsert($account, 'trimp', 'ATL_DAYS', '7');
        $repository->updateOrInsert($account, 'data', 'VO2MAX_FORM', '42');
        $repository->updateOrInsert($account, 'data', 'BASIC_ENDURANCE', '85');
        $repository->updateOrInsert($account, 'data', 'MAX_CTL', '45');
        $repository->updateOrInsert($account, 'data', 'MAX_ATL', '67');
        $repository->updateOrInsert($account, 'data', 'MAX_TRIMP', '123');
        $repository->updateOrInsert($otherAccount, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $repository->updateOrInsert($otherAccount, 'data', 'VO2MAX_FORM', '77');
        $repository->updateOrInsert($otherAccount, 'data', 'MAX_CTL', '88');

        $this->Client->catchExceptions(false);
        $this->loginClient($this->Client, $account, 'default');

        $page = $this->Client->request('GET', '/my/activity-sum');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Monthly chart:', $page->filter('.panel-heading h1')->text());
        $this->assertGreaterThan(0, $page->filter('.panel-menu li.active')->count());

        $page = $this->Client->xmlHttpRequest('GET', '/my/activity-sum?type=week');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Weekly chart:', $page->filter('.panel-heading h1')->text());
        $this->assertGreaterThan(0, $page->filter('.panel-menu li.active')->count());

        $page = $this->Client->request('GET', '/settings?key=config_tab_general&external=true');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#headline'));
        $this->assertCount(7, $page->filter('form#config_tab_general fieldset'));

        $page = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_general');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(7, $page->filter('form#config_tab_general fieldset'));
        $this->assertSame('metric', $page->filter('select[name="DISTANCE_UNIT_SYSTEM"] option[selected]')->attr('value'));
        $token = (string) $page->filter('form#config_tab_general input[name="_token"]')->attr('value');
        $this->assertNotSame('', $token);

        $settings = [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
            'DB_DISPLAY_MODE' => 'month',
            'ELEVATION_TRESHOLD' => '5',
            'VO2MAX_DAYS' => '31',
            'ATL_DAYS' => '5',
        ];
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('imperial', $page->filter('select[name="DISTANCE_UNIT_SYSTEM"] option[selected]')->attr('value'));
        $this->assertCount(2, $page->filter('#settings-messages .d-alert-warning'));
        $this->assertCount(4, $page->filter('#settings-messages .d-alert-info strong'));
        $this->assertCount(1, $page->filter('#settings-messages .d-alert-info sub'));
        $this->assertCount(1, $page->filter('template[data-runalyze-command="change-data-browser-range"]'));

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('#settings-messages .d-alert'));
        $this->assertCount(0, $page->filter('template[data-runalyze-command="change-data-browser-range"]'));

        $this->getEntityManager()->clear();
        $this->assertSame('imperial', $repository->findForAccountAndKey($account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
        $this->assertSame('month', $repository->findForAccountAndKey($account, 'DB_DISPLAY_MODE')?->getValue());
        $this->assertSame('5', $repository->findForAccountAndKey($account, 'ELEVATION_TRESHOLD')?->getValue());
        $this->assertSame('31', $repository->findForAccountAndKey($account, 'VO2MAX_DAYS')?->getValue());
        $this->assertSame('5', $repository->findForAccountAndKey($account, 'ATL_DAYS')?->getValue());

        foreach (['VO2MAX_FORM', 'BASIC_ENDURANCE', 'MAX_CTL', 'MAX_ATL', 'MAX_TRIMP'] as $key) {
            $this->assertSame('0', $repository->findForAccountAndKey($account, $key)?->getValue());
        }

        $this->assertSame('metric', $repository->findForAccountAndKey($otherAccount, 'DISTANCE_UNIT_SYSTEM')?->getValue());
        $this->assertSame('77', $repository->findForAccountAndKey($otherAccount, 'VO2MAX_FORM')?->getValue());
        $this->assertSame('88', $repository->findForAccountAndKey($otherAccount, 'MAX_CTL')?->getValue());
    }

    public function testGeneralSettingsAcceptCompleteRenderedFormSubmission(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_general');
        $this->assertStatusCode(200, $this->Client);

        $form = $page->filter('form#config_tab_general');
        $this->assertCount(1, $form);
        $this->assertCount(52, $form->filter('select, input:not([type="hidden"]):not([type="submit"])'));
        $this->assertCount(17, $form->filter('input[type="checkbox"]'));
        $this->assertCount(17, $form->filter('input[type="hidden"][name$="_sent"]'));
        $this->assertCount(0, $form->filter('[name="RUNNINGSPORT"]'));
        $this->assertCount(21, $form->filter('select'));
        $this->assertCount(1, $form->filter('button[rel="tooltip"][aria-label="Help: for weather: Location"]'));
        $this->assertSame('m', $form->filter('#VO2MAX_CORRECTION_POSITIVE_ELEVATION + span')->text());

        $values = $form->filter('button[type="submit"]')->form([
            'PLZ' => 'Berlin, de',
        ])->getPhpValues();
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $values);

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#submit-info'));
        $this->assertCount(7, $page->filter('form#config_tab_general fieldset'));
        $this->assertSame('Berlin, de', $page->filter('input[name="PLZ"]')->attr('value'));

        $this->getEntityManager()->clear();
        $repository = self::getContainer()->get(ConfRepository::class);
        $this->assertSame('Berlin, de', $repository->findForAccountAndKey($this->Account, 'PLZ')?->getValue());
    }

    public function testGeneralSettingsUseRequestBodyAndPersistDistanceUnitChange(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');

        $token = $this->generalSettingsToken();
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true&DISTANCE_UNIT_SYSTEM=metric', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#submit-info'));
        $this->assertCount(1, $page->filter('#settings-messages a.window[href="/settings/sport"]'));
        $this->assertCount(1, $page->filter('template[data-runalyze-command="reload-content"]'));
        $this->assertSame('imperial', $page->filter('select[name="DISTANCE_UNIT_SYSTEM"] option[selected]')->attr('value'));

        $this->getEntityManager()->clear();
        $this->assertSame('imperial', self::getContainer()->get(ConfRepository::class)->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());

        $page = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_general');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('imperial', $page->filter('select[name="DISTANCE_UNIT_SYSTEM"] option[selected]')->attr('value'));
        $this->assertCount(0, $page->filter('#submit-info'));
    }

    public function testGeneralSettingsRejectForeignSportIdsBeforeWritingAnyValue(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->getEntityManager()->find(Account::class, $this->Account->getId());
        $this->assertInstanceOf(Account::class, $account);
        $this->Account = $account;

        $sports = $this->getEntityManager()->getRepository(Sport::class);
        $ownSport = $sports->findOneBy([
            'account' => $this->Account->getId(),
        ], [
            'id' => 'DESC',
        ]);
        $foreignSport = $sports->findOneBy([
            'account' => $otherAccount->getId(),
        ], [
            'id' => 'DESC',
        ]);
        $this->assertInstanceOf(Sport::class, $ownSport);
        $this->assertInstanceOf(Sport::class, $foreignSport);

        $repository = self::getContainer()->get(ConfRepository::class);
        $originalMainSport = $repository->findForAccountAndKey($this->Account, 'MAINSPORT')?->getValue();
        $originalRunningSport = $repository->findForAccountAndKey($this->Account, 'RUNNINGSPORT')?->getValue();
        $this->assertNotNull($originalMainSport);
        $this->assertNotNull($originalRunningSport);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');

        $this->loginClient($this->Client, $this->Account, 'default');

        $token = $this->generalSettingsToken();
        foreach (['MAINSPORT', 'RUNNINGSPORT'] as $key) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key => (string) $foreignSport->getId(),
            ]);
            $this->assertStatusCode(400, $this->Client);

            $this->getEntityManager()->clear();
            $this->assertSame($originalMainSport, $repository->findForAccountAndKey($this->Account, 'MAINSPORT')?->getValue());
            $this->assertSame($originalRunningSport, $repository->findForAccountAndKey($this->Account, 'RUNNINGSPORT')?->getValue());
            $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
        }

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'MAINSPORT' => (string) $ownSport->getId(),
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame((string) $ownSport->getId(), $page->filter('select[name="MAINSPORT"] option[selected]')->attr('value'));

        $this->getEntityManager()->clear();
        $this->assertSame((string) $ownSport->getId(), $repository->findForAccountAndKey($this->Account, 'MAINSPORT')?->getValue());
        $this->assertSame($originalRunningSport, $repository->findForAccountAndKey($this->Account, 'RUNNINGSPORT')?->getValue());
    }

    public function testSettingsRejectMalformedFormValuesBeforeWriting(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $this->loginClient($this->Client, $this->Account, 'default');

        $token = $this->generalSettingsToken();
        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
            'MAINSPORT' => ['1'],
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
            'MAINSPORT_sent' => '1',
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_plugins&form=true', [
            'plugin_modus_1' => ['1'],
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
    }

    public function testGeneralSettingsRejectMissingInvalidAndPluginCsrfTokens(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $this->loginClient($this->Client, $this->Account, 'default');

        $token = $this->generalSettingsToken();
        $pluginPage = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_plugins');
        $this->assertStatusCode(200, $this->Client);
        $pluginToken = (string) $pluginPage->filter('form#config_tab_plugins input[name="_token"]')->attr('value');

        foreach ([
            [],
            [
                '_token' => 'invalid',
            ],
            [
                '_token' => $pluginToken,
            ],
        ] as $invalidData) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $invalidData + [
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->Client->xmlHttpRequest('POST', '/settings?form=true', [
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?form=true', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#submit-info'));
        $this->getEntityManager()->clear();
        $this->assertSame('imperial', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
    }

    public function testGeneralSettingsRejectInvalidChoicesBeforeWriting(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->generalSettingsToken();

        foreach (['WEEK_START', 'WEIGHT_UNIT', 'ENERGY_UNIT', 'TEMPERATURE_UNIT', 'HEART_RATE_UNIT'] as $key) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key => 'invalid-choice',
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'invalid-choice',
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
            'ENERGY_UNIT_sent' => '1',
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
    }

    public function testActivityAndCalendarSettingsValidateChoicesBeforeWriting(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->generalSettingsToken();

        $choices = [
            'GMAP_PATH_PRECISION' => '10',
            'GMAP_PATH_BREAK' => '30',
            'TRAINING_PLOT_MODE' => 'pacepulse',
            'TRAINING_PLOT_PRECISION' => '500points',
            'PACE_Y_LIMIT_MIN' => '240',
            'PACE_Y_LIMIT_MAX' => '600',
            'PACE_Y_AXIS_TYPE' => 'LINEAR',
            'TRAINING_DECIMALS' => '2',
            'ELEVATION_METHOD' => 'none',
            'TRAINING_CREATE_MODE' => 'form',
            'TRAINING_SORT_SPORTS' => 'alpha',
            'TRAINING_SORT_TYPES' => 'id-desc',
            'TRAINING_SORT_SHOES' => 'alpha',
            'DB_DISPLAY_MODE' => 'month',
        ];

        foreach (array_keys($choices) as $key) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key => 'invalid-choice',
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
            'TRAINING_DECIMALS_sent' => '1',
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
        ] + $choices);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()->clear();
        foreach ($choices as $key => $value) {
            $this->assertSame($value, $page->filter('select[name="' . $key . '"] option[selected]')->attr('value'));
            $this->assertSame($value, $repository->findForAccountAndKey($this->Account, $key)?->getValue());
        }
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
    }

    public function testGeneralSettingsRejectInvalidNumbersBeforeWriting(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->generalSettingsToken();

        $invalidValues = [
            'ELEVATION_TRESHOLD' => '-1',
            'VO2MAX_DAYS' => '0',
            'VO2MAX_CORRECTION_POSITIVE_ELEVATION' => '2.5',
            'VO2MAX_CORRECTION_NEGATIVE_ELEVATION' => '-1m',
            'ATL_DAYS' => '0',
            'CTL_DAYS' => '-42',
            'BE_MIN_KM_FOR_LONGJOG' => '-1',
            'BE_DAYS_FOR_LONGJOGS' => '0',
            'BE_DAYS_FOR_WEEK_KM' => '0',
            'BE_DAYS_FOR_WEEK_KM_MIN' => '0',
            'VO2MAX_MANUAL_CORRECTOR' => '2,01',
            'VO2MAX_MANUAL_VALUE' => '55garbage',
            'BE_PERCENTAGE_WEEK_KM' => '1,01',
        ];

        foreach ($invalidValues as $key => $value) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key => $value,
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        foreach (['VO2MAX_DAYS', 'ATL_DAYS', 'CTL_DAYS', 'BE_DAYS_FOR_LONGJOGS', 'BE_DAYS_FOR_WEEK_KM', 'BE_DAYS_FOR_WEEK_KM_MIN'] as $key) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key => '36501',
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        foreach (['ATL_DAYS', 'BE_PERCENTAGE_WEEK_KM'] as $key) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key . '_sent' => '1',
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->getEntityManager()->clear();
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
    }

    public function testGeneralSettingsAcceptSignedIntegersCommaDecimalsAndOptionalValues(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->generalSettingsToken();

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'ELEVATION_TRESHOLD' => '0',
            'VO2MAX_CORRECTION_NEGATIVE_ELEVATION' => '-2',
            'VO2MAX_MANUAL_CORRECTOR' => '0,9',
            'VO2MAX_MANUAL_VALUE' => '55,5',
            'BE_PERCENTAGE_WEEK_KM' => '0,68',
        ]);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()->clear();
        $repository = self::getContainer()->get(ConfRepository::class);
        $this->assertSame('0', $repository->findForAccountAndKey($this->Account, 'ELEVATION_TRESHOLD')?->getValue());
        $this->assertSame('-2', $repository->findForAccountAndKey($this->Account, 'VO2MAX_CORRECTION_NEGATIVE_ELEVATION')?->getValue());
        $this->assertSame('0.9', $repository->findForAccountAndKey($this->Account, 'VO2MAX_MANUAL_CORRECTOR')?->getValue());
        $this->assertSame('55,5', $repository->findForAccountAndKey($this->Account, 'VO2MAX_MANUAL_VALUE')?->getValue());
        $this->assertSame('0.68', $repository->findForAccountAndKey($this->Account, 'BE_PERCENTAGE_WEEK_KM')?->getValue());

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'VO2MAX_MANUAL_VALUE' => '',
            'VO2MAX_MANUAL_CORRECTOR' => '',
        ]);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('', $repository->findForAccountAndKey($this->Account, 'VO2MAX_MANUAL_VALUE')?->getValue());
        $this->assertSame('', $repository->findForAccountAndKey($this->Account, 'VO2MAX_MANUAL_CORRECTOR')?->getValue());
    }

    public function testGeneralSettingsRecalculateShapesOncePerSubmissionForTheAuthenticatedAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->getEntityManager()->find(Account::class, $this->Account->getId());
        $this->assertInstanceOf(Account::class, $account);
        $this->Account = $account;

        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'data', 'VO2MAX_FORM', '42');
        $repository->updateOrInsert($this->Account, 'data', 'BASIC_ENDURANCE', '85');
        $repository->updateOrInsert($otherAccount, 'data', 'VO2MAX_FORM', '77');
        $repository->updateOrInsert($otherAccount, 'data', 'BASIC_ENDURANCE', '88');

        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->generalSettingsToken();

        $settings = [
            '_token' => $token,
            'VO2MAX_DAYS' => '31',
            'VO2MAX_MANUAL_CORRECTOR' => '0.9',
            'BE_DAYS_FOR_LONGJOGS' => '71',
            'BE_PERCENTAGE_WEEK_KM' => '0.68',
        ];
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(2, $page->filter('#settings-messages .d-alert-info'));
        $this->assertStringContainsString('42.0', $page->filter('#settings-messages .d-alert-info')->eq(0)->text());
        $this->assertStringContainsString('85', $page->filter('#settings-messages .d-alert-info')->eq(1)->text());
        $this->assertSame('2', $page->filter('#settings-messages .d-alert-info sub')->text());
        $this->assertSame('0.0', $page->filter('#settings-messages .d-alert-info')->eq(0)->filter('strong')->text());
        $this->assertSame('0 %', $page->filter('#settings-messages .d-alert-info')->eq(1)->filter('strong')->text());

        $this->getEntityManager()->clear();
        $repository = self::getContainer()->get(ConfRepository::class);
        $this->assertSame('0', $repository->findForAccountAndKey($this->Account, 'VO2MAX_FORM')?->getValue());
        $this->assertSame('0', $repository->findForAccountAndKey($this->Account, 'BASIC_ENDURANCE')?->getValue());
        $this->assertSame('77', $repository->findForAccountAndKey($otherAccount, 'VO2MAX_FORM')?->getValue());
        $this->assertSame('88', $repository->findForAccountAndKey($otherAccount, 'BASIC_ENDURANCE')?->getValue());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('#settings-messages .d-alert-info'));

        $settings['VO2MAX_DAYS'] = '32';
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(2, $page->filter('#settings-messages .d-alert-info'));

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'VO2MAX_MANUAL_VALUE' => '45,5',
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#settings-messages .d-alert-info'));
        $this->assertStringContainsString('Marathon shape', $page->filter('#settings-messages .d-alert-info')->text());
    }

    public function testGeneralSettingsRecalculateTrimpMaximaOncePerChangedSubmission(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->getEntityManager()->find(Account::class, $this->Account->getId());
        $this->assertInstanceOf(Account::class, $account);
        $this->Account = $account;

        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'data', 'MAX_CTL', '45');
        $repository->updateOrInsert($this->Account, 'data', 'MAX_ATL', '67');
        $repository->updateOrInsert($this->Account, 'data', 'MAX_TRIMP', '123');
        $repository->updateOrInsert($otherAccount, 'data', 'MAX_CTL', '77');
        $repository->updateOrInsert($otherAccount, 'data', 'MAX_ATL', '88');
        $repository->updateOrInsert($otherAccount, 'data', 'MAX_TRIMP', '99');

        $this->loginClient($this->Client, $this->Account, 'default');
        $settings = [
            '_token' => $this->generalSettingsToken(),
            'ATL_DAYS' => '5',
            'CTL_DAYS' => '9',
        ];

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(2, $page->filter('#settings-messages .d-alert-info'));
        $this->assertStringContainsString('45', $page->filter('#settings-messages .d-alert-info')->eq(0)->text());
        $this->assertStringContainsString('67', $page->filter('#settings-messages .d-alert-info')->eq(1)->text());
        $this->assertSame('1', $page->filter('#settings-messages .d-alert-info')->eq(0)->filter('strong')->text());
        $this->assertSame('1', $page->filter('#settings-messages .d-alert-info')->eq(1)->filter('strong')->text());

        $this->getEntityManager()->clear();
        $repository = self::getContainer()->get(ConfRepository::class);
        $this->assertSame('0', $repository->findForAccountAndKey($this->Account, 'MAX_CTL')?->getValue());
        $this->assertSame('0', $repository->findForAccountAndKey($this->Account, 'MAX_ATL')?->getValue());
        $this->assertSame('0', $repository->findForAccountAndKey($this->Account, 'MAX_TRIMP')?->getValue());
        $this->assertSame('77', $repository->findForAccountAndKey($otherAccount, 'MAX_CTL')?->getValue());
        $this->assertSame('88', $repository->findForAccountAndKey($otherAccount, 'MAX_ATL')?->getValue());
        $this->assertSame('99', $repository->findForAccountAndKey($otherAccount, 'MAX_TRIMP')?->getValue());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('#settings-messages .d-alert-info'));

        $settings['ATL_DAYS'] = '6';
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(2, $page->filter('#settings-messages .d-alert-info'));
    }

    public function testGeneralSettingsRejectInternalAndInvalidFieldsBeforeWriting(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $repository->updateOrInsert($this->Account, 'activity-form', 'FORMULAR_SHOW_SPORT', 'true');
        $repository->updateOrInsert($this->Account, 'activity-view', 'TRAINING_LEAFLET_LAYER', 'OpenStreetMap');
        $repository->updateOrInsert($this->Account, 'activity-form', 'GARMIN_IGNORE_IDS', '2013-02-28T08:29:54Z');
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->generalSettingsToken();

        $invalidValues = [
            'FORMULAR_SHOW_SPORT_sent' => 'true',
            'TRAINING_LEAFLET_LAYER' => 'other',
            'GARMIN_IGNORE_IDS' => 'other',
            'UNKNOWN_SETTING' => '1',
            'TRAINING_MAP_SHOW_FIRST' => 'false',
            'PLZ' => str_repeat('x', 256),
        ];

        foreach ($invalidValues as $key => $value) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key => $value,
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->getEntityManager()->clear();
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
        $this->assertSame('true', $repository->findForAccountAndKey($this->Account, 'FORMULAR_SHOW_SPORT')?->getValue());
        $this->assertSame('OpenStreetMap', $repository->findForAccountAndKey($this->Account, 'TRAINING_LEAFLET_LAYER')?->getValue());
        $this->assertSame('2013-02-28T08:29:54Z', $repository->findForAccountAndKey($this->Account, 'GARMIN_IGNORE_IDS')?->getValue());
    }

    public function testPresentationCommandsUseChangedAccountSettings(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->getEntityManager()->find(Account::class, $this->Account->getId());
        $this->assertInstanceOf(Account::class, $account);
        $this->Account = $account;

        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'data-browser', 'DB_DISPLAY_MODE', 'week');
        $repository->updateOrInsert($this->Account, 'activity-view', 'ELEVATION_TRESHOLD', '3');
        $repository->updateOrInsert($otherAccount, 'data-browser', 'DB_DISPLAY_MODE', 'week');

        $this->loginClient($this->Client, $this->Account, 'default');
        $settings = [
            '_token' => $this->generalSettingsToken(),
            'DB_DISPLAY_MODE' => 'month',
            'ELEVATION_TRESHOLD' => '5',
        ];

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('template[data-runalyze-command="change-data-browser-range"][data-runalyze-range="month"]'));
        $this->assertStringContainsString('Database cleanup', $page->filter('#settings-messages')->text());
        $this->assertSame('Database cleanup', $page->filter('#settings-messages .d-alert-warning em')->text());

        $this->getEntityManager()->clear();
        $repository = self::getContainer()->get(ConfRepository::class);
        $this->assertSame('month', $repository->findForAccountAndKey($this->Account, 'DB_DISPLAY_MODE')?->getValue());
        $this->assertSame('week', $repository->findForAccountAndKey($otherAccount, 'DB_DISPLAY_MODE')?->getValue());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('template[data-runalyze-command="change-data-browser-range"]'));
        $this->assertStringNotContainsString('Database cleanup', $page->filter('#settings-messages')->text());
        $this->assertCount(0, $page->filter('#settings-messages .d-alert-warning'));

        $settings['DB_DISPLAY_MODE'] = 'week';
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('template[data-runalyze-command="change-data-browser-range"][data-runalyze-range="week"]'));
    }

    public function testGeneralSettingsPreserveCheckboxPresence(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'activity-view', 'TRAINING_MAP_SHOW_FIRST', 'false');
        $repository->updateOrInsert($this->Account, 'activity-view', 'TRAINING_MAP_ZOOM_ON_SCROLL', 'true');

        $token = $this->generalSettingsToken();

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'TRAINING_MAP_SHOW_FIRST' => 'on',
            'TRAINING_MAP_SHOW_FIRST_sent' => 'true',
            'PLZ' => 'Berlin, de',
        ]);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('true', $repository->findForAccountAndKey($this->Account, 'TRAINING_MAP_SHOW_FIRST')?->getValue());
        $this->assertSame('true', $repository->findForAccountAndKey($this->Account, 'TRAINING_MAP_ZOOM_ON_SCROLL')?->getValue());
        $this->assertSame('Berlin, de', $repository->findForAccountAndKey($this->Account, 'PLZ')?->getValue());

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'TRAINING_MAP_SHOW_FIRST_sent' => 'true',
            'PLZ' => '',
        ]);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('false', $repository->findForAccountAndKey($this->Account, 'TRAINING_MAP_SHOW_FIRST')?->getValue());
        $this->assertSame('true', $repository->findForAccountAndKey($this->Account, 'TRAINING_MAP_ZOOM_ON_SCROLL')?->getValue());
        $this->assertSame('', $repository->findForAccountAndKey($this->Account, 'PLZ')?->getValue());
    }

    private function generalSettingsToken(): string
    {
        $page = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_general');
        $this->assertStatusCode(200, $this->Client);
        $token = (string) $page->filter('form#config_tab_general input[name="_token"]')->attr('value');
        $this->assertNotSame('', $token);

        return $token;
    }

    public function testMainSportOptionsAreScopedToTheAuthenticatedAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();

        foreach ([$this->Account, $otherAccount, $this->Account] as $index => $account) {
            $sports = $this->getEntityManager()->getRepository(Sport::class)->findBy([
                'account' => $account->getId(),
            ], [
                'id' => 'ASC',
            ]);
            $expected = array_map(static fn (Sport $sport): string => (string) $sport->getId(), $sports);
            $this->assertNotEmpty($expected);

            $this->loginClient($this->Client, $account, 'default');
            $page = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_general');

            $this->assertStatusCode(200, $this->Client);
            $this->assertSame($expected, $page->filter('select[name="MAINSPORT"] option')->each(
                static fn (Crawler $option): ?string => $option->attr('value')
            ));

            if ($index === 0) {
                $entityManager = $this->getEntityManager();
                $owner = $entityManager->find(Account::class, $account->getId());
                $this->assertInstanceOf(Account::class, $owner);

                $sport = new Sport()
                    ->setAccount($owner)
                    ->setName('New account sport');
                $entityManager->persist($sport);
                $entityManager->flush();
            }
        }
    }

    public function testPluginSettingsPreserveFlatFormFieldsAndPersistChanges(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_plugins');

        $this->assertStatusCode(200, $this->Client);
        $form = $page->filter('form#config_tab_plugins');
        $this->assertCount(1, $form);
        $this->assertSame('/settings/plugins', $form->attr('action'));
        $this->assertCount(1, $form->filter('input[name="configTabKey"][value="config_tab_plugins"]'));
        $this->assertCount(3, $form->filter('legend[data-runalyze-fieldset-exclusive]'));
        $this->assertCount(1, $form->filter('button[name="submit"][type="submit"]'));
        $this->assertCount(2, $form->filter('fieldset.collapsed'));
        $this->assertCount(2, $form->filter('legend button[aria-expanded="false"]'));
        $this->assertCount(1, $form->filter('legend button[aria-expanded="true"]'));
        $this->assertSame(['_legend_0', '_legend_1', '_legend_2'], $form->filter('fieldset')->each(
            static fn (Crawler $fieldset): ?string => $fieldset->attr('id')
        ));

        $select = $form->filter('select[name^="plugin_modus_"]')->first();
        $this->assertCount(1, $select);
        $id = (int) substr((string) $select->attr('name'), strlen('plugin_modus_'));
        $this->assertGreaterThan(0, $id);
        $row = $form->filter('[id="' . $id . '_tr"]');
        $this->assertCount(1, $row->filter('input[name="plugin_order_' . $id . '"][data-runalyze-row-position]'));
        $this->assertCount(1, $row->filter('button[data-runalyze-row-move="up"][aria-label^="Move up: "]'));
        $this->assertCount(1, $row->filter('button[data-runalyze-row-move="down"][aria-label^="Move down: "]'));
        $this->assertSame(['1', '2', '0'], $select->filter('option')->each(
            static fn (Crawler $option): ?string => $option->attr('value')
        ));

        $token = (string) $form->filter('input[name="_token"]')->attr('value');
        $this->assertNotSame('', $token);
        $plugin = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $plugin);
        $active = $plugin->getActive() === Plugin::STATE_ACTIVE ? Plugin::STATE_HIDDEN : Plugin::STATE_ACTIVE;
        $order = $plugin->getOrder() + 1;

        foreach ([
            [
                'plugin_modus_' . $id => (string) $active,
                'plugin_order_' . $id => (string) $order,
            ],
            [
                '_token' => 'invalid',
                'plugin_modus_' . $id => (string) $active,
                'plugin_order_' . $id => (string) $order,
            ],
            [
                '_token' => $token,
                'plugin_modus_' . $id => '1.5',
                'plugin_order_' . $id => (string) $order,
            ],
            [
                '_token' => $token,
                'plugin_modus_' . $id => (string) $active,
                'plugin_order_' . $id => '256',
            ],
            [
                '_token' => $token,
                'plugin_modus_' . $id => (string) $active,
            ],
            [
                '_token' => $token,
                'plugin_modus_0' => '1',
                'plugin_order_0' => '1',
            ],
        ] as $invalidData) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_plugins&form=true', $invalidData);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->getEntityManager()->clear();
        $unchanged = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $unchanged);
        $this->assertSame($plugin->getActive(), $unchanged->getActive());
        $this->assertSame($plugin->getOrder(), $unchanged->getOrder());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_plugins&form=true', [
            '_token' => $token,
            'plugin_modus_' . $id => (string) $active,
            'plugin_order_' . $id => (string) $order,
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#submit-info'));
        $this->assertCount(1, $page->filter('template[data-runalyze-command="reload-content"]'));
        $this->assertSame((string) $active, $page->filter('select[name="plugin_modus_' . $id . '"] option[selected]')->attr('value'));

        $this->getEntityManager()->clear();
        $saved = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $saved);
        $this->assertSame($active, $saved->getActive());
        $this->assertSame($order, $saved->getOrder());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_plugins&form=true', [
            '_token' => $token,
            'plugin_modus_' . $id => (string) $active,
            'plugin_order_' . $id => (string) $order,
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#submit-info'));
        $this->assertCount(0, $page->filter('template[data-runalyze-command="reload-content"]'));

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_plugins&form=true', [
            '_token' => $token,
            'plugin_modus_' . $id => '0',
            'plugin_order_' . $id => '255',
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('template[data-runalyze-command="reload-content"]'));
        $this->getEntityManager()->clear();
        $saved = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $saved);
        $this->assertSame(Plugin::STATE_INACTIVE, $saved->getActive());
        $this->assertSame(255, $saved->getOrder());
    }

    public function testPluginSettingsCanBeOpenedAndSavedAsFullPage(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->request('GET', '/settings/plugins?key=config_tab_general');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#headline'));
        $form = $page->filter('main#page [data-runalyze-dashboard-url="/dashboard"] form#config_tab_plugins:not(.ajax)');
        $this->assertCount(1, $form);
        $this->assertSame('/settings/plugins', $form->attr('action'));
        $token = (string) $form->filter('input[name="_token"]')->attr('value');
        $this->assertNotSame('', $token);
        $this->assertCount(0, $page->filter('#main #submit-info, #main template[data-runalyze-command]'));
        $this->assertCount(1, $page->filter('#panels > template[data-runalyze-command="reload-plugins"]'));

        $select = $form->filter('select[name^="plugin_modus_"]')->first();
        $id = (int) substr((string) $select->attr('name'), strlen('plugin_modus_'));
        $order = (string) $form->filter('input[name="plugin_order_' . $id . '"]')->attr('value');
        $active = $select->filter('option[selected]')->attr('value') === '0' ? '1' : '0';
        $page = $this->Client->request('POST', '/settings/plugins', [
            '_token' => $token,
            'plugin_modus_' . $id => $active,
            'plugin_order_' . $id => $order,
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('main#page #submit-info'));
        $this->assertCount(0, $page->filter('#main template[data-runalyze-command]'));
        $this->assertCount(1, $page->filter('#panels > template[data-runalyze-command="reload-plugins"]'));
        $this->assertSame($active, $page->filter('select[name="plugin_modus_' . $id . '"] option[selected]')->attr('value'));
        $page = $this->Client->request('GET', '/settings/plugins');
        $this->assertSame($active, $page->filter('select[name="plugin_modus_' . $id . '"] option[selected]')->attr('value'));
    }

    #[DataProvider('settingsTabRequests')]
    public function testWindowConfigActionSelectsAndSubmitsTabs(
        string $method,
        string $query,
        bool $showPlugins,
        bool $showSaved
    ): void {
        $this->loginClient($this->Client, $this->Account, 'default');
        $parameters = [];
        if ($method === 'POST' && $showPlugins) {
            $tokenPage = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_plugins');
            $parameters['_token'] = (string) $tokenPage->filter('input[name="_token"]')->attr('value');
        }
        $page = $this->Client->xmlHttpRequest($method, '/settings?' . $query, $parameters);

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount((int) $showPlugins, $page->filter('#config_tab_plugins'));
        $this->assertCount((int) $showSaved, $page->filter('#submit-info'));
        $this->assertCount(1, $page->filter('template[data-runalyze-command="reset-overlay-classes"]'));
        $this->assertStringNotContainsString('Runalyze.Overlay.removeClasses();', (string) $this->Client->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{string, string, bool, bool}>
     */
    public static function settingsTabRequests(): iterable
    {
        yield 'tab fragment' => ['GET', 'key=config_tab_plugins', true, false];
        yield 'external tab' => ['GET', 'key=config_tab_plugins&external=true', true, false];
        yield 'form URL in a GET' => ['GET', 'key=config_tab_plugins&form=true', true, false];
        yield 'submitted tab' => ['POST', 'key=config_tab_plugins&form=true', true, true];
        yield 'unknown submitted tab' => ['POST', 'key=unknown&form=true', false, false];
    }

    #[DataProvider('retiredConfigurationRequests')]
    public function testRetiredConfigurationRouteDoesNotModifyPreferences(string $key, string $value): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'activity-form', 'GARMIN_IGNORE_IDS', '2013-02-28T08:29:54Z');
        $repository->updateOrInsert($this->Account, 'activity-form', 'FORMULAR_SHOW_SPORT', 'true');
        $repository->updateOrInsert($this->Account, 'activity-view', 'TRAINING_LEAFLET_LAYER', 'OpenStreetMap');

        $this->Client->request('GET', '/call/ajax.change.Config.php?' . http_build_query([
            'key' => $key,
            'value' => $value,
        ]));

        $this->assertStatusCode(404, $this->Client);
        $this->getEntityManager()->clear();
        $this->assertSame('2013-02-28T08:29:54Z', $repository->findForAccountAndKey($this->Account, 'GARMIN_IGNORE_IDS')?->getValue());
        $this->assertSame('true', $repository->findForAccountAndKey($this->Account, 'FORMULAR_SHOW_SPORT')?->getValue());
        $this->assertSame('OpenStreetMap', $repository->findForAccountAndKey($this->Account, 'TRAINING_LEAFLET_LAYER')?->getValue());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function retiredConfigurationRequests(): iterable
    {
        yield 'ignored activity' => ['garmin-ignore', '2020-06-15T10:00:00Z'];
        yield 'fieldset visibility' => ['show-SPORT', 'false'];
        yield 'map layer' => ['leaflet-layer', 'OpenStreetMap (de)'];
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
        $this->assertStringContainsString('multi editor is limited', (string) $form->filter('label[for="send-to-multi-editor"] [rel="tooltip"]')->attr('title'));
    }

    public function testWindowsPlotSumDataActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/my/activity-sum');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testWindowsPlotSumDataActionRendersForAuthenticatedUserWithoutLeakingASessionException(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/my/activity-sum');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Monthly chart:', $page->filter('.panel-heading h1')->text());
        $this->assertGreaterThan(0, $page->filter('.panel-menu li.active a[href^="/my/activity-sum?type=month&y=last12months"]')->count());
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }
}
