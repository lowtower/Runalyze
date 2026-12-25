<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Dashboard;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DataBrowserMode;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DataBrowserView;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfigurationLoader;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetTable;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DbalDatasetMetadata;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Component\Html\ActionIcon;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DataBrowserFactory;
use Runalyze\Dataset\Keys;
use Runalyze\Parameter\Application\Timezone;
use Runalyze\Profile\View\DatasetPrivacyProfile;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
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

        $publicRow = null;

        foreach ($data['days'] as $row) {
            if (str_contains((string) $row['row_attributes'], 'id="training_' . self::PUBLIC_TRAINING_ID . '"')) {
                $publicRow = $row;
            }
        }

        $this->assertNotNull($publicRow, 'The public activity must be rendered as a clickable training row.');
        $this->assertStringContainsString($this->expectedPublicActivityUrl(), (string) $publicRow['row_attributes']);
        $this->assertSame('<td class="link">' . ActionIcon::ADD_GREEN . '</td>', $publicRow['additional_columns_html']);
        $this->assertCount(1, array_filter($data['days'], static fn (array $row): bool => ! $row['is_empty']));
    }

    public function testOwnerCanIncludeAReadOnlyRowForPrivateActivity(): void
    {
        $data = $this->dataBrowser(true)->templateData($this->sharedActivityUrls());
        $rows = array_values(array_filter($data['days'], static fn (array $row): bool => ! $row['is_empty']));

        $this->assertCount(2, $rows);
        $this->assertCount(1, array_filter($rows, static fn (array $row): bool => $row['row_attributes'] === ''));
    }

    public function testDatasetColumnsAndControlsFollowTheBrowserVisibility(): void
    {
        $sql = 'INSERT INTO runalyze_dataset (keyid, accountid, position, privacy) VALUES (?, ?, ?, ?)';
        $this->connection->executeStatement($sql, [Keys::TITLE, self::ACCOUNT_ID, 1, DatasetPrivacyProfile::PRIVATE_KEY]);
        $this->connection->executeStatement($sql, [Keys::SETTING, self::ACCOUNT_ID, 2, DatasetPrivacyProfile::PUBLIC_KEY]);
        $this->connection->executeStatement($sql, [Keys::SHARED_LINK, self::ACCOUNT_ID, 3, DatasetPrivacyProfile::PUBLIC_KEY]);
        $this->connection->executeStatement($sql, [Keys::OPEN_TAB, self::ACCOUNT_ID, 4, DatasetPrivacyProfile::PRIVATE_KEY]);
        $this->connection->executeStatement('UPDATE runalyze_training SET title = ? WHERE id = ?', ['Private column value', self::PUBLIC_TRAINING_ID]);

        $privateData = $this->createBrowser([
            'start' => LocalTime::fromString('2020-01-13 00:00:00')->getTimestamp(),
            'end' => LocalTime::fromString('2020-01-19 23:59:59')->getTimestamp(),
        ])->templateData($this->sharedActivityUrls());
        $privateCells = implode('', array_column($privateData['days'], 'cells_html'));
        $this->assertStringContainsString('Private column value', $privateCells);
        $this->assertStringContainsString('data-action="privacy"', $privateCells);
        $this->assertStringContainsString('href="/dashboard?id=' . self::PUBLIC_TRAINING_ID . '#statistics-scrolltag" target="_blank" data-runalyze-stop-propagation', $privateCells);
        $this->assertStringContainsString('href="' . $this->expectedPublicActivityUrl() . '" target="_blank" data-runalyze-stop-propagation', $privateCells);
        $this->assertStringNotContainsString('onclick=', $privateCells);

        $publicData = $this->dataBrowser(false)->templateData($this->sharedActivityUrls());
        $publicCells = implode('', array_column($publicData['days'], 'cells_html'));
        $this->assertStringNotContainsString('Private column value', $publicCells);
        $this->assertStringNotContainsString('data-action="privacy"', $publicCells);
        $this->assertStringNotContainsString('data-runalyze-stop-propagation', $publicCells);
        $this->assertStringContainsString($this->expectedPublicActivityUrl(), $publicCells);
    }

    public function testShortActivitiesUsePublicRoutesOnlyForPublicActivities(): void
    {
        $this->connection->executeStatement('UPDATE runalyze_sport SET short = 1 WHERE id = ' . self::SPORT_ID);
        $data = $this->dataBrowser(true)->templateData($this->sharedActivityUrls());
        $shortLinks = implode('', array_column($data['days'], 'short_links_html'));

        $this->assertStringContainsString($this->expectedPublicActivityUrl(), $shortLinks);
        $this->assertStringNotContainsString('Training.load(' . self::PRIVATE_TRAINING_ID, $shortLinks);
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

        $this->assertCount(1, $data['sport_links']);
        $this->assertStringContainsString('href="' . self::ATHLETE_URL . '?start=', (string) $data['sport_links'][0]);
        $this->assertStringContainsString('&amp;sport=' . self::SPORT_ID, (string) $data['sport_links'][0]);
        $this->assertStringContainsString('<a class="window" href="' . self::ATHLETE_URL . '?type=month"', (string) $data['icon_links'][0]);
        $this->assertStringContainsString('<a class="window" href="' . self::ATHLETE_URL . '?type=week"', (string) $data['icon_links'][1]);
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

        $sport = $browser->getSports()[self::SPORT_ID];

        foreach ([true, false] as $active) {
            $link = $browser->getSportLink(self::SPORT_ID, $sport['name'], $sport['icon'], $active);

            $this->assertStringContainsString('title="Running"', $link);
            $this->assertStringNotContainsString('title="Laufen"', $link);
        }
    }

    public function testSportLinkEscapesUserDefinedNameInTitleAttribute(): void
    {
        $browser = $this->dataBrowser(false);

        $link = $browser->getSportLink(self::SPORT_ID, 'Run "A" & B', 'fa-running', false);

        $this->assertStringContainsString('title="Run &quot;A&quot; &amp; B"', $link);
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
        $this->assertStringContainsString('href="' . htmlspecialchars($nextUrl, ENT_QUOTES) . '" target="publicList"', $browser->navigationLinks());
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
        $this->assertSame($start, $data['timestamp_start']);
        $this->assertSame($end, $data['timestamp_end']);
        $this->assertStringContainsString('href="call/call.DataBrowser.display.php?start=', (string) $data['navigation_links']);
        $this->assertStringContainsString('<a class="window" href="call/window.plotSumData.php?type=month"', (string) $data['icon_links'][0]);
        $this->assertStringContainsString('<a class="window" href="call/window.plotSumData.php?type=week"', (string) $data['icon_links'][1]);
        $this->assertStringContainsString('<a data-size="small" class="window" href="activity/add"', (string) $data['icon_links'][2]);
        $this->assertStringContainsString('<a class="window tab" href="settings/dataset"', (string) $data['hover_links']);

        $data = $this->createBrowser([
            'start' => 'invalid',
            'end' => (string) $end,
        ], preferences: [
            'data-browser.DB_DISPLAY_MODE' => DataBrowserMode::MONTH,
        ])->templateData();

        $this->assertSame(LocalTime::fromString('2026-12-01 00:00:00 UTC')->getTimestamp(), $data['timestamp_start']);
        $this->assertSame(LocalTime::fromString('2026-12-31 23:59:59 UTC')->getTimestamp(), $data['timestamp_end']);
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

        $dates = array_column($data['days'], 'date_html');
        $this->assertCount(3, $dates);
        $this->assertStringStartsWith($tomorrow->format('d.m.'), $dates[0]);
        $this->assertStringNotContainsString('href=', (string) $dates[0]);
        $this->assertStringContainsString('activity/new?date=31.12.2026', (string) $dates[1]);
        $this->assertStringContainsString('<strong>', (string) $dates[1]);
        $this->assertStringContainsString('<a data-size="small" class="window" href="activity/new?date=' . $yesterday->format('d.m.Y') . '"', (string) $dates[2]);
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
        $this->assertCount(2, $data['days']);
        $this->assertStringStartsWith('16.01.', (string) $data['days'][0]['date_html']);
        $this->assertStringStartsWith('15.01.', (string) $data['days'][1]['date_html']);
        $this->assertStringContainsString('start=' . $query['start'] . '&amp;end=' . $query['end'], (string) $data['title']);
    }

    public function testDatasetMetadataRemainsWithItsContextAcrossAccounts(): void
    {
        $translator = new FakeTranslator();
        $viewer = $this->metadataContext(self::ACCOUNT_ID, 'Viewer', false);

        $this->assertSame('#Viewer tag ', Keys::get(Keys::TAGS, $translator)->stringFor($viewer));
        $this->assertStringContainsString('Viewer shoes', Keys::get(Keys::COMPLETE_EQUIPMENT, $translator)->stringFor($viewer));

        $this->insertAccount(self::OWNER_ACCOUNT_ID, 'databrowser_shared_owner');
        $owner = $this->metadataContext(self::OWNER_ACCOUNT_ID, 'Owner', true);
        $translator = new FakeTranslator();
        $table = new DatasetTable(DatasetConfiguration::fromRows([], $translator), $translator);
        $this->assertSame('#Owner tag ', Keys::get(Keys::TAGS, $translator)->stringFor($owner));
        $this->assertSame('Owner shoes', Keys::get(Keys::MAIN_EQUIPMENT, $translator)->stringFor($owner));
        $this->assertStringContainsString('Owner shoes', Keys::get(Keys::COMPLETE_EQUIPMENT, $translator)->stringFor($owner));
        $this->assertStringContainsString('Owner sport', $table->codeForShortLink($owner));
        $this->assertSame('#Viewer tag ', Keys::get(Keys::TAGS, $translator)->stringFor($viewer));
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
        $account->method('getTimezone')->willReturn(Timezone::UTC);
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
