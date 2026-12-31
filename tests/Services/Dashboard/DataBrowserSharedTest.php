<?php

declare(strict_types=1);

namespace App\Tests\Services\Dashboard;

use App\Component\Activity\Weather\WeatherSource;
use App\Component\Configuration\Parameter\DataBrowserMode;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Dataset\DataBrowserView;
use App\Component\Dataset\DatasetConfiguration;
use App\Component\Dataset\DatasetConfigurationLoader;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetKey;
use App\Component\Dataset\DatasetTable;
use App\Component\Dataset\DbalDatasetMetadata;
use App\Component\Date\LocalTime;
use App\Entity\Account;
use App\Services\Activity\SharedActivityUrlGenerator;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Dashboard\DataBrowserFactory;
use App\Tests\Component\Activity\RendersTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class DataBrowserSharedTest extends KernelTestCase
{
    use RendersTemplatesTrait;

    private const int ACCOUNT_ID = 123456;

    private const int OWNER_ACCOUNT_ID = 123457;

    private const string USERNAME = 'databrowser_shared_test';

    private const string ATHLETE_URL = '/runalyze/athlete/' . self::USERNAME;

    private const int SPORT_ID = 654321;

    private const int PUBLIC_TRAINING_ID = 111111;

    private const int PRIVATE_TRAINING_ID = 222222;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();

        $this->insertAccount(self::ACCOUNT_ID, self::USERNAME);
        $this->insertSport();
        $this->insertTraining(self::PUBLIC_TRAINING_ID, '2020-01-15 10:00:00', true);
        $this->insertTraining(self::PRIVATE_TRAINING_ID, '2020-01-16 10:00:00', false);
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->connection) && $this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function testThatAPublicActivityIsRenderedWithThePublicLinkColumn(): void
    {
        $data = $this->dataBrowser(false)->templateData($this->sharedActivityUrls());

        $this->assertFalse($data['all_days_empty']);

        $page = $this->render($data);
        $rows = $page->filter('li.training');

        $this->assertCount(1, $rows);
        $this->assertSame('training_' . self::PUBLIC_TRAINING_ID, $rows->attr('id'));
        $this->assertSame(
            [[(string) self::PUBLIC_TRAINING_ID, $this->expectedPublicActivityUrl(), $this->expectedPublicActivityUrl()]],
            $rows->filter('a.training')->extract(['rel', 'href', 'data-runalyze-training-url'])
        );
    }

    public function testOwnerCanIncludeAReadOnlyRowForPrivateActivity(): void
    {
        $data = $this->dataBrowser(true)->templateData($this->sharedActivityUrls());
        $page = $this->render($data);

        $this->assertCount(2, $page->filter('li.training'));
        $this->assertCount(1, $page->filter('li.training[id] a.training'));
        $this->assertCount(0, $page->filter('li.training:not([id]) a.training'));
    }

    public function testWeatherAttributionFollowsPublicRowsAndTemperatureSummary(): void
    {
        $this->connection->executeStatement('INSERT INTO runalyze_dataset (keyid, accountid, position, privacy) VALUES (?, ?, ?, ?)', [DatasetKey::Temperature->value, self::ACCOUNT_ID, 1, 1]);
        $this->connection->executeStatement('UPDATE runalyze_training SET temperature = 12, weather_source = ? WHERE id = ?', [WeatherSource::OpenMeteo->value, self::PUBLIC_TRAINING_ID]);
        $this->connection->executeStatement('UPDATE runalyze_training SET temperature = 14, weather_source = ? WHERE id = ?', [WeatherSource::MeteostatNet->value, self::PRIVATE_TRAINING_ID]);

        $public = $this->render($this->dataBrowser(false)->templateData($this->sharedActivityUrls()));
        $this->assertCount(1, $public->filter('[data-weather-attribution] a[href="https://open-meteo.com/"]'));
        $this->assertSame('[1]', $public->filter('li.training sup[data-weather-footnote]')->text());
        $this->assertCount(0, $public->filter('[data-weather-attribution] a[href="https://meteostat.net/"]'));

        $withPrivate = $this->render($this->dataBrowser(true)->templateData($this->sharedActivityUrls()));
        $this->assertCount(1, $withPrivate->filter('[data-weather-attribution] a[href="https://open-meteo.com/"]'));
        $this->assertCount(1, $withPrivate->filter('[data-weather-attribution] a[href="https://meteostat.net/"]'));

        $this->connection->executeStatement('UPDATE runalyze_sport SET short = 1 WHERE id = ?', [self::SPORT_ID]);
        $summary = $this->render($this->dataBrowser(false)->templateData($this->sharedActivityUrls()));
        $this->assertCount(0, $summary->filter('li.training'));
        $this->assertSame('[1]', $summary->filter('#data-browser-summary sup[data-weather-footnote]')->text());
        $this->assertCount(1, $summary->filter('[data-weather-attribution] a[href="https://open-meteo.com/"]'));

        $this->connection->executeStatement('UPDATE runalyze_dataset SET privacy = 0 WHERE accountid = ? AND keyid = ?', [self::ACCOUNT_ID, DatasetKey::Temperature->value]);
        $hidden = $this->render($this->dataBrowser(false)->templateData($this->sharedActivityUrls()));
        $this->assertCount(0, $hidden->filter('[data-weather-attribution]'));
    }

    public function testDatasetColumnsAndControlsFollowTheBrowserVisibility(): void
    {
        $sql = 'INSERT INTO runalyze_dataset (keyid, accountid, position, privacy) VALUES (?, ?, ?, ?)';
        $this->connection->executeStatement($sql, [DatasetKey::Title->value, self::ACCOUNT_ID, 1, 0]);
        $this->connection->executeStatement($sql, [DatasetKey::Setting->value, self::ACCOUNT_ID, 2, 1]);
        $this->connection->executeStatement($sql, [DatasetKey::SharedLink->value, self::ACCOUNT_ID, 3, 1]);
        $this->connection->executeStatement($sql, [DatasetKey::OpenTab->value, self::ACCOUNT_ID, 4, 0]);
        $this->connection->executeStatement('UPDATE runalyze_training SET title = ? WHERE id = ?', ['Private column value', self::PUBLIC_TRAINING_ID]);

        $privateData = $this->createBrowser([
            'start' => LocalTime::fromString('2020-01-13 00:00:00')->getTimestamp(),
            'end' => LocalTime::fromString('2020-01-19 23:59:59')->getTimestamp(),
        ])->templateData($this->sharedActivityUrls());
        $privateCells = $this->cells($privateData);
        $this->assertStringContainsString('Private column value', $privateCells);
        $this->assertStringContainsString('data-action="privacy"', $privateCells);
        $this->assertStringContainsString('href="dashboard?id=' . self::PUBLIC_TRAINING_ID . '#statistics-scrolltag" target="_blank"', $privateCells);
        $this->assertStringContainsString('href="' . $this->expectedPublicActivityUrl() . '" target="_blank"', $privateCells);
        $this->assertStringNotContainsString('onclick=', $privateCells);

        $publicData = $this->dataBrowser(false)->templateData($this->sharedActivityUrls());
        $publicCells = $this->cells($publicData);
        $this->assertStringNotContainsString('Private column value', $publicCells);
        $this->assertStringNotContainsString('data-action="privacy"', $publicCells);
        $this->assertStringContainsString($this->expectedPublicActivityUrl(), $publicCells);
    }

    public function testShortActivitiesUsePublicRoutesOnlyForPublicActivities(): void
    {
        $this->connection->executeStatement('UPDATE runalyze_sport SET short = 1 WHERE id = ' . self::SPORT_ID);
        $data = $this->dataBrowser(true)->templateData($this->sharedActivityUrls());
        $page = $this->render($data);

        $this->assertCount(2, $page->filter('li[class] span[data-runalyze-tooltip][title="Running: 30:00"]'));
        $this->assertSame([[(string) self::PUBLIC_TRAINING_ID, $this->expectedPublicActivityUrl()]], $page->filter('ol a.training')->extract(['rel', 'data-runalyze-training-url']));
    }

    private function sharedActivityUrls(): SharedActivityUrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add('shared-activity', new Route('/shared/{activityHash}'));

        return new SharedActivityUrlGenerator(new UrlGenerator($routes, new RequestContext('/runalyze', 'GET', 'example.test', 'https')));
    }

    private function expectedPublicActivityUrl(): string
    {
        return 'https://example.test/runalyze/shared/' . base_convert((string) self::PUBLIC_TRAINING_ID, 10, 35);
    }

    public function testPublicListSportLinkSelectsAnUnfilteredSport(): void
    {
        $data = $this->createBrowser([
            'start' => LocalTime::fromString('2020-01-13 00:00:00')->getTimestamp(),
            'end' => LocalTime::fromString('2020-01-19 23:59:59')->getTimestamp(),
        ], self::ATHLETE_URL)->templateData();

        $page = $this->render($data);

        $this->assertCount(1, $data['sport_links']);
        $this->assertStringStartsWith(self::ATHLETE_URL . '?start=', (string) $data['sport_links'][0]['link']['href']);
        $this->assertStringEndsWith('&sport=' . self::SPORT_ID, (string) $data['sport_links'][0]['link']['href']);
        $this->assertSame([self::ATHLETE_URL . '?type=month', self::ATHLETE_URL . '?type=week'], $page->filter('header details a:not(.ajax)')->extract(['href']));
        $this->assertSame(self::ATHLETE_URL, $page->filter('#data-browser-calendar form')->attr('action'));
        $this->assertCount(0, $page->filter('a[href$="settings/dataset"]'));
    }

    public function testSportLinksPreserveStoredNamesWithoutTranslatingThem(): void
    {
        $translator = new Translator('de');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', [
            'Running' => 'Laufen',
        ], 'de');

        $browser = $this->createBrowser([
            'start' => LocalTime::fromString('2020-01-13 00:00:00')->getTimestamp(),
            'end' => LocalTime::fromString('2020-01-19 23:59:59')->getTimestamp(),
        ], self::ATHLETE_URL, translator: $translator);

        $this->assertSame(['Running'], array_column($browser->templateData()['sport_links'], 'name'));
    }

    public function testUserDefinedSportNameIsEscaped(): void
    {
        $name = 'Run "A" & <b>';
        $this->connection->update('runalyze_sport', [
            'name' => $name,
        ], [
            'id' => self::SPORT_ID,
        ]);
        $page = $this->render($this->dataBrowser(false)->templateData());

        $this->assertCount(1, $page->filter('nav a.ajax')->reduce(static fn (Crawler $link): bool => $link->text() === $name));
        $this->assertSame('1x ' . $name, $page->filter('#data-browser-summary li span')->first()->text());
    }

    public function testTheLinkOfTheSelectedSportRemovesTheFilter(): void
    {
        $sport = $this->dataBrowser(false)->templateData()['sport_links'][0];

        $this->assertTrue($sport['is_selected']);
        $this->assertStringNotContainsString('sport=', (string) $sport['link']['href']);
    }

    #[DataProvider('publicDateRanges')]
    public function testPublicNavigationMovesToTheAdjacentPeriod(string $start, string $end, string $nextStart, string $nextEnd): void
    {
        $browser = $this->createBrowser([
            'start' => LocalTime::fromString($start)->getTimestamp(),
            'end' => LocalTime::fromString($end)->getTimestamp(),
            'sport' => self::SPORT_ID,
        ], self::ATHLETE_URL);

        $nextUrl = self::ATHLETE_URL . '?start=' . LocalTime::fromString($nextStart)->getTimestamp()
            . '&end=' . LocalTime::fromString($nextEnd)->getTimestamp() . '&sport=' . self::SPORT_ID;
        $this->assertSame($nextUrl, $browser->templateData()['navigation']['next']['href']);
        $this->assertSame('publicList', $browser->templateData()['navigation']['next']['target']);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function publicDateRanges(): iterable
    {
        yield 'year' => ['2020-01-01 00:00:00', '2020-12-31 23:59:59', '2021-01-01 00:00:00', '2021-12-31 23:59:59'];
        yield 'month ending on leap day' => ['2020-01-01 00:00:00', '2020-01-31 23:59:59', '2020-02-01 00:00:00', '2020-02-29 23:59:59'];
    }

    public function testDataBrowserKeepsExplicitDatesAndUsesMonthPreferenceForInvalidDates(): void
    {
        $start = LocalTime::fromString('2020-01-13 00:00:00')->getTimestamp();
        $end = LocalTime::fromString('2020-01-19 23:59:59')->getTimestamp();
        $data = $this->createBrowser([
            'start' => (string) $start,
            'end' => (string) $end,
        ])->templateData();
        $this->assertSame($start, $data['start']->getTimestamp());
        $this->assertSame($end, $data['end']->getTimestamp());
        $page = $this->render($data);
        $this->assertCount(7, $page->filter('header nav a.ajax[href^="databrowser?start="]'));
        $this->assertSame(['3. week'], $page->filter('header nav a[aria-current="true"]')->each(static fn (Crawler $link): string => $link->text()));
        $this->assertSame('/calendar', $page->filter('#data-browser-calendar form[method="get"]')->attr('action'));
        $this->assertCount(1, $page->filter('a:not(.window):not(.ajax)[href="/activity-sum?type=month"]'));
        $this->assertCount(1, $page->filter('a:not(.window):not(.ajax)[href="/activity-sum?type=week"]'));
        $this->assertCount(1, $page->filter('a:not(.window):not(.ajax)[href="/settings/dataset"]'));
        $this->assertCount(1, $page->filter('a.ajax#refreshDataBrowser'));

        $data = $this->createBrowser([
            'start' => 'invalid',
            'end' => (string) $end,
        ], preferences: [
            'data-browser.DB_DISPLAY_MODE' => DataBrowserMode::MONTH,
        ])->templateData();

        $this->assertSame(LocalTime::fromString('2026-12-01 00:00:00 UTC')->getTimestamp(), $data['start']->getTimestamp());
        $this->assertSame(LocalTime::fromString('2026-12-31 23:59:59 UTC')->getTimestamp(), $data['end']->getTimestamp());
    }

    #[DataProvider('formDates')]
    public function testTheFormForTheTimeRangeSendsDates(string $start, string $end, string $expectedStart, string $expectedEnd): void
    {
        $data = $this->createBrowser([
            'start' => $start,
            'end' => $end,
        ], preferences: [
            'data-browser.DB_DISPLAY_MODE' => DataBrowserMode::MONTH,
        ])->templateData();

        $this->assertSame($expectedStart, $data['start']->format('Y-m-d H:i:s'));
        $this->assertSame($expectedEnd, $data['end']->format('Y-m-d H:i:s'));
        $this->assertSame([substr($expectedStart, 0, 10), substr($expectedEnd, 0, 10)], $this->render($data)->filter('#data-browser-calendar input[type="date"]')->extract(['value']));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function formDates(): iterable
    {
        yield 'valid' => ['2020-01-13', '2020-01-19', '2020-01-13 00:00:00', '2020-01-19 23:59:59'];
        yield 'single day' => ['2020-01-13', '2020-01-13', '2020-01-13 00:00:00', '2020-01-13 23:59:59'];
        yield 'reversed' => ['2020-01-19', '2020-01-13', '2020-01-13 00:00:00', '2020-01-19 23:59:59'];
        yield 'impossible date' => ['2020-02-30', '2020-03-13', '2026-12-01 00:00:00', '2026-12-31 23:59:59'];
    }

    public function testPrivateBrowserUsesTheRequestedDaysForCreationLinksAndReverseOrder(): void
    {
        $yesterday = LocalTime::fromString('2026-12-30 00:00:00 UTC');
        $tomorrow = LocalTime::fromString('2027-01-01 23:59:59 UTC');
        $data = $this->createBrowser([
            'start' => $yesterday->getTimestamp(),
            'end' => $tomorrow->getTimestamp(),
        ], preferences: [
            'data-browser.DB_SHOW_CREATELINK_FOR_DAYS' => 'true',
            'data-browser.DB_REVERSE_MODE' => 'true',
            'data-browser.DB_SHOW_ACTIVE_DAYS_ONLY' => 'false',
        ])->templateData();

        $dates = $this->render($data)
            ->filter('[data-day]');

        $this->assertCount(3, $dates);
        $this->assertStringStartsWith($tomorrow->format('d.m.'), $dates->eq(0)->text());
        $this->assertCount(0, $dates->eq(0)->filter('a'));
        $this->assertSame('activity/new?date=31.12.2026', $dates->eq(1)->filter('a:not(.window):not(.ajax)')->attr('href'));
        $this->assertCount(1, $dates->eq(1)->filter('strong'));
        $this->assertSame('activity/new?date=30.12.2026', $dates->eq(2)->filter('a:not(.window):not(.ajax)')->attr('href'));
    }

    public function testAnEmptyRangeShowsAMessageIfOnlyActiveDaysAreListed(): void
    {
        $data = $this->createBrowser([
            'start' => LocalTime::fromString('2019-01-01 00:00:00')->getTimestamp(),
            'end' => LocalTime::fromString('2019-01-07 23:59:59')->getTimestamp(),
        ], preferences: [
            'data-browser.DB_SHOW_ACTIVE_DAYS_ONLY' => 'true',
        ])->templateData();

        $this->assertSame([], $data['rows']);
        $this->assertSame('There are no activities for this time range.', $this->render($data)->filter('#data-browser-container p')->text());
    }

    public function testExplicitBrowserPreferencesControlSharedView(): void
    {
        $translator = new FakeTranslator();
        $preferences = [
            'data-browser.DB_SHOW_DATASET_LABELS' => 'false',
            'data-browser.DB_SHOW_ACTIVE_DAYS_ONLY' => 'true',
            'data-browser.DB_REVERSE_MODE' => 'true',
            'general.WEEK_START' => '0',
        ];

        $query = [
            'start' => LocalTime::fromString('2020-01-12 00:00:00')->getTimestamp(),
            'end' => LocalTime::fromString('2020-01-18 23:59:59')->getTimestamp(),
        ];

        $browser = $this->createBrowser($query, self::ATHLETE_URL, true, $translator, $preferences);
        $data = $browser->templateData($this->sharedActivityUrls());

        $this->assertFalse($data['show_labels']);
        $this->assertTrue($data['show_active_days_only']);
        $this->assertSame(['16.01.2020', '15.01.2020'], array_column(array_column($data['rows'], 'date'), 'date'));
        $this->assertSame('', $data['rows'][0]['separator']);
        $this->assertStringContainsString('start=' . $query['start'] . '&end=' . $query['end'], (string) $data['title_links'][2]['link']['href']);
    }

    public function testDatasetMetadataRemainsWithItsContextAcrossAccounts(): void
    {
        $translator = new FakeTranslator();
        $viewer = $this->metadataContext(self::ACCOUNT_ID, 'Viewer', false);

        $this->assertSame('#Viewer tag ', DatasetKey::Tags->column($translator)->contentFor($viewer));
        $this->assertStringContainsString('Viewer shoes', $this->renderCell(DatasetKey::CompleteEquipment->column($translator)->contentFor($viewer)));

        $this->insertAccount(self::OWNER_ACCOUNT_ID, 'databrowser_shared_owner');
        $owner = $this->metadataContext(self::OWNER_ACCOUNT_ID, 'Owner', true);
        $translator = new FakeTranslator();
        $table = new DatasetTable(DatasetConfiguration::fromRows([], $translator), $translator);
        $this->assertSame('#Owner tag ', DatasetKey::Tags->column($translator)->contentFor($owner));
        $this->assertSame('Owner shoes', DatasetKey::MainEquipment->column($translator)->contentFor($owner));
        $this->assertStringContainsString('Owner shoes', $this->renderCell(DatasetKey::CompleteEquipment->column($translator)->contentFor($owner)));
        $this->assertStringContainsString('Owner sport', (string) $table->shortLinkIcon($owner));
        $this->assertSame('#Viewer tag ', DatasetKey::Tags->column($translator)->contentFor($viewer));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function render(array $data): Crawler
    {
        return new Crawler(self::getContainer()->get(\Twig\Environment::class)->render('dashboard/data_browser/index.html.twig', $data));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function cells(array $data): string
    {
        return implode('', array_map($this->renderCell(...), array_column(array_merge(...array_column($data['rows'], 'cells')), 'content')));
    }

    private function metadataContext(int $accountId, string $prefix, bool $isShared): DatasetContext
    {
        $this->connection->executeStatement('INSERT INTO runalyze_equipment_type (accountid, name) VALUES (?, ?)', [$accountId, 'Shoes']);
        $equipmentTypeId = (int) $this->connection->lastInsertId();

        $this->connection->executeStatement('INSERT INTO runalyze_sport (accountid, name, main_equipmenttypeid) VALUES (?, ?, ?)', [$accountId, $prefix . ' sport', $equipmentTypeId]);
        $sportId = (int) $this->connection->lastInsertId();

        $this->connection->executeStatement('INSERT INTO runalyze_equipment (accountid, typeid, name, notes) VALUES (?, ?, ?, ?)', [$accountId, $equipmentTypeId, $prefix . ' shoes', '']);
        $equipmentId = (int) $this->connection->lastInsertId();

        $this->connection->executeStatement('INSERT INTO runalyze_tag (accountid, tag) VALUES (?, ?)', [$accountId, $prefix . ' tag']);
        $tagId = (int) $this->connection->lastInsertId();

        $translator = new FakeTranslator();

        return new DatasetContext([
            'sportid' => $sportId,
            's' => 1800,
            'concat_equipment' => (string) $equipmentId,
            'concat_tags' => (string) $tagId,
        ], $translator, new DbalDatasetMetadata($this->connection, $accountId, 'runalyze_'), isShared: $isShared, configuration: new RunalyzeConfigurationList($translator));
    }

    private function dataBrowser(bool $showPrivateActivities): DataBrowserView
    {
        return $this->createBrowser([
            'start' => (string) LocalTime::fromString('2020-01-13 00:00:00')->getTimestamp(),
            'end' => (string) LocalTime::fromString('2020-01-19 23:59:59')->getTimestamp(),
            'sport' => (string) self::SPORT_ID,
        ], self::ATHLETE_URL, $showPrivateActivities);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $preferences
     */
    private function createBrowser(
        array $query,
        ?string $athleteUrl = null,
        bool $showPrivateActivities = false,
        ?TranslatorInterface $translator = null,
        array $preferences = []
    ): DataBrowserView {
        $translator ??= new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, $preferences);
        $manager = $this->createStub(ConfigurationManager::class);
        $manager->method('getList')->willReturn($configuration);
        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(self::ACCOUNT_ID);
        $account->method('getDateTimeZone')->willReturnCallback(static fn (): DateTimeZone => new DateTimeZone('UTC'));
        $factory = new DataBrowserFactory(
            $this->connection,
            new DatasetConfigurationLoader($this->connection, $translator, 'runalyze_'),
            $manager,
            $translator,
            'runalyze_',
            new MockClock('2026-12-31 23:30:00 UTC')
        );

        return $factory->create($account, $query, $athleteUrl, $showPrivateActivities);
    }

    private function insertAccount(int $accountId, string $username): void
    {
        $this->connection->insert('runalyze_account', [
            'id' => $accountId,
            'username' => $username,
            'mail' => $username . '@example.test',
        ]);
    }

    private function insertSport(): void
    {
        $this->connection->executeStatement('INSERT INTO `runalyze_sport` (`id`, `name`, `accountid`) VALUES (' . self::SPORT_ID . ', "Running", ' . self::ACCOUNT_ID . ')');
    }

    private function insertTraining(int $id, string $localStartTime, bool $isPublic): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `accountid`, `sportid`, `time`, `s`, `distance`, `is_public`) '
            . 'VALUES (' . $id . ', ' . self::ACCOUNT_ID . ', ' . self::SPORT_ID . ', '
            . LocalTime::fromString($localStartTime)->getTimestamp() . ', 1800, 10, ' . ($isPublic ? 1 : 0) . ')'
        );
    }
}
