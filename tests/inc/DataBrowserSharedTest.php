<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Configuration;
use Runalyze\Dataset\Context;
use Runalyze\Dataset\DefaultConfiguration;
use Runalyze\Dataset\Keys;
use Runalyze\Model\Factory;
use Runalyze\Parameter\Application\DataBrowserMode;
use Runalyze\Profile\View\DatasetPrivacyProfile;
use Runalyze\Tests\DatabaseTestCase;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Util\LocalTime;
use Runalyze\View\Dataset\Table;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class DataBrowserSharedTest extends DatabaseTestCase
{
    private const int ACCOUNT_ID = 123456;

    private const string USERNAME = 'databrowser_shared_test';

    private const string ATHLETE_URL = '/runalyze/athlete/' . self::USERNAME;

    private const int SPORT_ID = 654321;

    private const int PUBLIC_TRAINING_ID = 111111;

    private const int PRIVATE_TRAINING_ID = 222222;

    protected function setUp(): void
    {
        parent::setUp();

        SessionAccountHandler::setAccount([
            'id' => self::ACCOUNT_ID,
        ]);

        // Statements that the legacy db wrapper rewrites get the id of the shared
        // athlete, the same way a shared-page Frontend request sets it up.
        $this->DB->setAccountID(self::ACCOUNT_ID);

        $this->insertAccount();
        $this->insertSport();
        $this->insertTraining(self::PUBLIC_TRAINING_ID, '2020-01-15 10:00:00', true);
        $this->insertTraining(self::PRIVATE_TRAINING_ID, '2020-01-16 10:00:00', false);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        SessionAccountHandler::setAccount([
            'id' => 0,
            'username' => 'runalyze',
            'language' => 'de',
            'timezone' => '43',
            'mail' => 'noreply@runalyze.com',
        ]);

        // Reset the legacy db wrapper to its pristine state: as long as no
        // account id has been set, no statement is rewritten with an accountid.
        // Tests that run later in the same process depend on that.
        $accountID = new ReflectionProperty(PDOforRunalyze::class, 'accountID');
        $accountID->setValue($this->DB, false);

        $addsAccountID = new ReflectionProperty(PDOforRunalyze::class, 'addsAccountID');
        $addsAccountID->setValue($this->DB, true);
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
        $this->assertSame('<td class="link">' . Icon::$ADD_SMALL_GREEN . '</td>', $publicRow['additional_columns_html']);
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
        $columns = $this->DB->prepare('INSERT INTO ' . PREFIX . 'dataset (keyid, accountid, position, privacy) VALUES (?, ?, ?, ?)');
        $columns->execute([Keys::TITLE, self::ACCOUNT_ID, 1, DatasetPrivacyProfile::PRIVATE_KEY]);
        $columns->execute([Keys::SETTING, self::ACCOUNT_ID, 2, DatasetPrivacyProfile::PUBLIC_KEY]);
        $columns->execute([Keys::SHARED_LINK, self::ACCOUNT_ID, 3, DatasetPrivacyProfile::PUBLIC_KEY]);
        $columns->execute([Keys::OPEN_TAB, self::ACCOUNT_ID, 4, DatasetPrivacyProfile::PRIVATE_KEY]);
        $this->DB->prepare('UPDATE ' . PREFIX . 'training SET title = ? WHERE id = ?')
            ->execute(['Private column value', self::PUBLIC_TRAINING_ID]);

        $privateData = new DataBrowser(self::ACCOUNT_ID, [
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
        $this->DB->exec('UPDATE ' . PREFIX . 'sport SET short = 1 WHERE id = ' . self::SPORT_ID);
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
        $data = new DataBrowserShared(self::ACCOUNT_ID, [
            'start' => LocalTime::fromString('2020-01-13 00:00:00')->getTimestamp(),
            'end' => LocalTime::fromString('2020-01-19 23:59:59')->getTimestamp(),
        ], false, self::ATHLETE_URL, new \Runalyze\Tests\Fake\FakeTranslator())->templateData();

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

        $browser = new DataBrowserShared(self::ACCOUNT_ID, [
            'start' => LocalTime::fromString('2020-01-13 00:00:00')->getTimestamp(),
            'end' => LocalTime::fromString('2020-01-19 23:59:59')->getTimestamp(),
        ], false, self::ATHLETE_URL, $translator);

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
        $browser = new DataBrowserShared(self::ACCOUNT_ID, [
            'start' => LocalTime::fromString($start)->getTimestamp(),
            'end' => LocalTime::fromString($end)->getTimestamp(),
            'sport' => self::SPORT_ID,
        ], false, self::ATHLETE_URL, new \Runalyze\Tests\Fake\FakeTranslator());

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
        $data = new DataBrowser(self::ACCOUNT_ID, [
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

        $mode = Configuration::DataBrowser(new \Runalyze\Tests\Fake\FakeTranslator())->mode();
        $previous = $mode->valueAsString();
        try {
            $mode->set(DataBrowserMode::MONTH);
            $data = new DataBrowser(self::ACCOUNT_ID, [
                'start' => 'invalid',
                'end' => (string) $end,
            ])->templateData();

            $this->assertSame(LocalTime::fromString('first day of this month 00:00:00')->getTimestamp(), $data['timestamp_start']);
            $this->assertSame(LocalTime::fromString('last day of this month 23:59:59')->getTimestamp(), $data['timestamp_end']);
        } finally {
            $mode->set($previous);
        }
    }

    public function testPrivateBrowserUsesTheRequestedDaysForCreationLinksAndReverseOrder(): void
    {
        $yesterday = LocalTime::fromString('yesterday 00:00:00');
        $tomorrow = LocalTime::fromString('tomorrow 23:59:59');
        $options = Configuration::DataBrowser();
        $previousValues = [
            'DB_SHOW_CREATELINK_FOR_DAYS' => $options->showCreateLink() ? 'true' : 'false',
            'DB_REVERSE_MODE' => $options->reverseMode() ? 'true' : 'false',
            'DB_SHOW_ACTIVE_DAYS_ONLY' => $options->showActiveDaysOnly() ? 'true' : 'false',
        ];
        try {
            $options->setValues([
                'DB_SHOW_CREATELINK_FOR_DAYS' => 'true',
                'DB_REVERSE_MODE' => 'true',
                'DB_SHOW_ACTIVE_DAYS_ONLY' => 'false',
            ]);
            $data = new DataBrowser(self::ACCOUNT_ID, [
                'start' => $yesterday->getTimestamp(),
                'end' => $tomorrow->getTimestamp(),
            ])->templateData();

            $dates = array_column($data['days'], 'date_html');
            $this->assertCount(3, $dates);
            $this->assertStringStartsWith($tomorrow->format('d.m.'), $dates[0]);
            $this->assertStringNotContainsString('href=', (string) $dates[0]);
            $this->assertStringContainsString('<a data-size="small" class="window" href="activity/new?date=' . $yesterday->format('d.m.Y') . '"', (string) $dates[2]);
        } finally {
            $options->setValues($previousValues);
        }
    }

    public function testExplicitBrowserPreferencesOverrideLegacyConfiguration(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'data-browser.DB_SHOW_DATASET_LABELS' => 'false',
            'data-browser.DB_SHOW_ACTIVE_DAYS_ONLY' => 'true',
            'data-browser.DB_REVERSE_MODE' => 'true',
            'general.WEEK_START' => '0',
        ]);

        $query = [
            'start' => LocalTime::fromString('2020-01-12 00:00:00')->getTimestamp(),
            'end' => LocalTime::fromString('2020-01-18 23:59:59')->getTimestamp(),
        ];

        $browser = new DataBrowserShared(self::ACCOUNT_ID, $query, true, self::ATHLETE_URL, $translator, configuration: $configuration);
        $data = $browser->templateData($this->sharedActivityUrls());

        $this->assertFalse($data['show_labels']);
        $this->assertTrue($data['show_active_days_only']);
        $this->assertCount(2, $data['days']);
        $this->assertStringStartsWith('16.01.', (string) $data['days'][0]['date_html']);
        $this->assertStringStartsWith('15.01.', (string) $data['days'][1]['date_html']);
        $this->assertStringContainsString('start=' . $query['start'] . '&amp;end=' . ($query['end'] - 9), (string) $data['title']);
    }

    public function testDatasetMetadataRemainsWithItsContextAcrossAccounts(): void
    {
        $factory = new Factory();
        $factory->clearCache();
        try {
            $viewer = $this->metadataContext(self::ACCOUNT_ID, 'Viewer', false);

            $this->assertSame('#Viewer tag ', Keys::get(Keys::TAGS)->stringFor($viewer));
            $this->assertStringContainsString('Viewer shoes', (string) Keys::get(Keys::COMPLETE_EQUIPMENT)->stringFor($viewer));

            $owner = $this->metadataContext(1, 'Owner', true);
            $table = new Table(new DefaultConfiguration());
            $this->assertSame('#Owner tag ', Keys::get(Keys::TAGS)->stringFor($owner));
            $this->assertSame('Owner shoes', Keys::get(Keys::MAIN_EQUIPMENT)->stringFor($owner));
            $this->assertStringContainsString('Owner shoes', (string) Keys::get(Keys::COMPLETE_EQUIPMENT)->stringFor($owner));
            $this->assertStringContainsString('Owner sport', $table->codeForShortLink($owner));
            $this->assertSame('#Viewer tag ', Keys::get(Keys::TAGS)->stringFor($viewer));
        } finally {
            $factory->clearCache();
        }
    }

    private function metadataContext(int $accountId, string $prefix, bool $isShared): Context
    {
        $this->DB->prepare('INSERT INTO ' . PREFIX . 'equipment_type (accountid, name) VALUES (?, ?)')
            ->execute([$accountId, 'Shoes']);
        $equipmentTypeId = (int) $this->DB->lastInsertId();

        $this->DB->prepare('INSERT INTO ' . PREFIX . 'sport (accountid, name, main_equipmenttypeid) VALUES (?, ?, ?)')
            ->execute([$accountId, $prefix . ' sport', $equipmentTypeId]);
        $sportId = (int) $this->DB->lastInsertId();

        $this->DB->prepare('INSERT INTO ' . PREFIX . 'equipment (accountid, typeid, name, notes) VALUES (?, ?, ?, ?)')
            ->execute([$accountId, $equipmentTypeId, $prefix . ' shoes', '']);
        $equipmentId = (int) $this->DB->lastInsertId();

        $this->DB->prepare('INSERT INTO ' . PREFIX . 'tag (accountid, tag) VALUES (?, ?)')
            ->execute([$accountId, $prefix . ' tag']);
        $tagId = (int) $this->DB->lastInsertId();

        return new Context([
            'sportid' => $sportId,
            's' => 1800,
            'concat_equipment' => (string) $equipmentId,
            'concat_tags' => (string) $tagId,
        ], $accountId, isShared: $isShared);
    }

    private function dataBrowser(bool $showPrivateActivities): DataBrowserShared
    {
        return new DataBrowserShared(self::ACCOUNT_ID, [
            'start' => (string) LocalTime::fromString('2020-01-13 00:00:00')->getTimestamp(),
            'end' => (string) LocalTime::fromString('2020-01-19 23:59:59')->getTimestamp(),
            'sport' => (string) self::SPORT_ID,
        ], $showPrivateActivities, self::ATHLETE_URL, new \Runalyze\Tests\Fake\FakeTranslator());
    }

    private function insertAccount(): void
    {
        $this->DB->exec('INSERT INTO `' . PREFIX . 'account` (`id`, `username`, `mail`) VALUES (' . self::ACCOUNT_ID . ', "' . self::USERNAME . '", "' . self::USERNAME . '@example.test")');
    }

    private function insertSport(): void
    {
        $this->DB->exec('INSERT INTO `' . PREFIX . 'sport` (`id`, `name`, `accountid`) VALUES (' . self::SPORT_ID . ', "Running", ' . self::ACCOUNT_ID . ')');
    }

    private function insertTraining(int $id, string $localStartTime, bool $isPublic): void
    {
        $this->DB->exec(
            'INSERT INTO `' . PREFIX . 'training` (`id`, `accountid`, `sportid`, `time`, `s`, `distance`, `is_public`) '
            . 'VALUES (' . $id . ', ' . self::ACCOUNT_ID . ', ' . self::SPORT_ID . ', '
            . LocalTime::fromString($localStartTime)->getTimestamp() . ', 1800, 10, ' . ($isPublic ? 1 : 0) . ')'
        );
    }
}
