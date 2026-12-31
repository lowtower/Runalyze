<?php

declare(strict_types=1);

namespace App\Tests\Component\Search;

use App\Component\Activity\Weather\WeatherSource;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Dataset\DatasetKey;
use App\Component\Search\SearchResults;
use App\Tests\Fake\FakeTranslator;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
#[Group('dependsOnOldDatabase')]
final class SearchResultsTest extends KernelTestCase
{
    private const int ACCOUNT_ID = 765431;

    private const int OTHER_ACCOUNT_ID = 765439;

    private Connection $DB;

    private string $databasePrefix;

    private MockClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new MockClock('2026-12-31T23:30:00+00:00');

        $this->databasePrefix = (string) self::getContainer()->getParameter('database_prefix.unittest');

        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $this->DB = $connection;
        $this->DB->beginTransaction();
        $this->DB->insert($this->databasePrefix . 'account', [
            'id' => self::ACCOUNT_ID,
            'username' => 'search-results-test',
            'mail' => 'search-results-test@example.test',
        ]);
        $this->DB->insert($this->databasePrefix . 'account', [
            'id' => self::OTHER_ACCOUNT_ID,
            'username' => 'search-results-other',
            'mail' => 'search-results-other@example.test',
        ]);
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->DB) && $this->DB->isTransactionActive()) {
                $this->DB->rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }

    /**
     * @param string|list<string> $from
     * @param string|list<string> $to
     */
    #[DataProvider('dateRanges')]
    public function testDateRangeFiltersInLocalTime(
        string|array $from,
        string|array $to,
        int $midnight,
        bool $valid
    ): void {
        $sportId = 765432;
        $statement = 'INSERT INTO `' . $this->databasePrefix . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`) VALUES (?, ?, ?, 1500, 5)';
        $ids = [];
        foreach ([$midnight - 1, $midnight, $midnight + 86399, $midnight + 86401] as $time) {
            $this->DB->executeStatement($statement, [self::ACCOUNT_ID, $sportId, $time]);
            $ids[] = (int) $this->DB->lastInsertId();
        }

        $filters = [
            'send-to-multi-editor' => '1',
            'sportid' => $sportId,
            'date-from' => $from,
            'date-to' => $to,
        ];
        $previousTimezone = date_default_timezone_get();
        try {
            date_default_timezone_set('Europe/Berlin');
            $results = new SearchResults($this->DB, new RunalyzeConfigurationList(new FakeTranslator()), self::ACCOUNT_ID, $this->databasePrefix, $filters, new FakeTranslator(), $this->clock->now()->getTimestamp());

            $this->assertSame($valid ? [$ids[2], $ids[1]] : [], $results->getIdsForMultiEditor());
        } finally {
            date_default_timezone_set($previousTimezone);
        }
    }

    /**
     * @return iterable<string, array{string|list<string>, string|list<string>, int, bool}>
     */
    public static function dateRanges(): iterable
    {
        $startOfDst = new DateTimeImmutable('2024-03-31 00:00 UTC')->getTimestamp();
        yield 'value of a date field' => ['2024-03-31', '2024-03-31', $startOfDst, true];
        yield 'impossible date of a date field' => ['2024-03-31', '2024-04-31', $startOfDst, false];
        yield 'date across daylight saving time' => ['31.3.24', '31.3.2024', $startOfDst, true];
        yield 'omitted year at local New Year' => ['1.1.', '1.1.', new DateTimeImmutable('2027-01-01 00:00 UTC')->getTimestamp(), true];
        yield 'explicit previous year at local New Year' => ['31.12.2026', '31.12.2026', new DateTimeImmutable('2026-12-31 00:00 UTC')->getTimestamp(), true];
        yield 'tomorrow in local time' => ['2.1.', '2.1.', new DateTimeImmutable('2027-01-02 00:00 UTC')->getTimestamp(), false];
        yield 'reversed range' => ['1.4.2024', '31.3.2024', $startOfDst, false];
        yield 'impossible calendar date' => ['31.3.2024', '31.4.2024', $startOfDst, false];
        yield 'array input' => [['31.3.2024'], '31.3.2024', $startOfDst, false];
        yield 'future range end' => ['31.3.2024', '31.3.2027', $startOfDst, false];
    }

    /**
     * @param array<int, string>|string $sportFilter
     * @param list<int> $expected
     */
    #[DataProvider('sportFilters')]
    public function testSportFilterAcceptsSingleAndMultipleIds(string|array $sportFilter, array $expected): void
    {
        $insert = 'INSERT INTO `' . $this->databasePrefix . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`) VALUES (?, ?, ?, 1500, 5)';
        $ids = [];
        foreach ([765432, 765433, 765434] as $index => $sportId) {
            $this->DB->executeStatement($insert, [self::ACCOUNT_ID, $sportId, 1700000000 + $index]);
            $ids[] = (int) $this->DB->lastInsertId();
        }

        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator);
        $results = new SearchResults($this->DB, $configuration, self::ACCOUNT_ID, $this->databasePrefix, [
            'send-to-multi-editor' => '1',
            'sportid' => $sportFilter,
        ], $translator, $this->clock->now()->getTimestamp());

        $this->assertSame(array_map(fn (int $index): int => $ids[$index], $expected), $results->getIdsForMultiEditor());
    }

    /**
     * @return iterable<string, array{string|array<int, string>, list<int>}>
     */
    public static function sportFilters(): iterable
    {
        yield 'single sport' => ['765433', [1]];
        yield 'multiple sports' => [[
            2 => '765432',
            5 => '765434',
        ], [2, 0]];
        yield 'empty selection matches no activities' => [[], []];
    }

    public function testPaceFilterRoundsEqualityAndUsesRawPaceForComparisons(): void
    {
        $sportId = 765432;
        $insert = 'INSERT INTO `' . $this->databasePrefix . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`) VALUES (?, ?, ?, ?, ?)';
        $this->DB->executeStatement($insert, [self::ACCOUNT_ID, $sportId, 1700000000, 1504, 5]);

        $faster = (int) $this->DB->lastInsertId();
        $this->DB->executeStatement($insert, [self::ACCOUNT_ID, $sportId, 1700000001, 1506, 5]);
        $slower = (int) $this->DB->lastInsertId();
        $this->DB->executeStatement($insert, [self::ACCOUNT_ID, $sportId, 1700000002, 1506, 0]);

        $configuration = new RunalyzeConfigurationList(new FakeTranslator());
        $filters = [
            'send-to-multi-editor' => '1',
            'sportid' => $sportId,
            'pace' => '5:00,6',
            'opt' => [
                'pace' => 'is',
            ],
        ];

        $this->assertSame([$slower, $faster], new SearchResults($this->DB, $configuration, self::ACCOUNT_ID, $this->databasePrefix, $filters, new FakeTranslator(), $this->clock->now()->getTimestamp())->getIdsForMultiEditor());

        $filters['opt']['pace'] = 'gt';
        $this->assertSame([$slower], new SearchResults($this->DB, $configuration, self::ACCOUNT_ID, $this->databasePrefix, $filters, new FakeTranslator(), $this->clock->now()->getTimestamp())->getIdsForMultiEditor());
    }

    public function testGradientFilterAcceptsDecimalCommaAndRequiresDistanceAndElevation(): void
    {
        $sportId = 765432;
        $insert = 'INSERT INTO `' . $this->databasePrefix . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`, `elevation`) VALUES (?, ?, ?, 1500, ?, ?)';
        $ids = [];
        foreach ([[5, 280], [5, 270], [0, 280], [5, 0]] as $i => [$distance, $elevation]) {
            $this->DB->executeStatement($insert, [self::ACCOUNT_ID, $sportId, 1700000000 + $i, $distance, $elevation]);
            $ids[] = (int) $this->DB->lastInsertId();
        }

        $configuration = new RunalyzeConfigurationList(new FakeTranslator());
        $filters = [
            'send-to-multi-editor' => '1',
            'sportid' => $sportId,
            'gradient' => '5,5',
            'opt' => [
                'gradient' => 'ge',
            ],
        ];

        $results = new SearchResults($this->DB, $configuration, self::ACCOUNT_ID, $this->databasePrefix, $filters, new FakeTranslator(), $this->clock->now()->getTimestamp());
        $this->assertSame([$ids[0]], $results->getIdsForMultiEditor());

        $filters['gradient'] = '0';
        $results = new SearchResults($this->DB, $configuration, self::ACCOUNT_ID, $this->databasePrefix, $filters, new FakeTranslator(), $this->clock->now()->getTimestamp());
        $this->assertSame([$ids[1], $ids[0]], $results->getIdsForMultiEditor());
    }

    /**
     * @param string|list<string>|null $order
     */
    #[DataProvider('sortDirections')]
    public function testSortDirectionUsesSupportedValues(string|array|null $order, bool $ascending): void
    {
        $sportId = 765432;
        $insert = 'INSERT INTO `' . $this->databasePrefix . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`) VALUES (?, ?, ?, 1500, 5)';
        $ids = [];
        foreach ([1700000000, 1700000001] as $timestamp) {
            $this->DB->executeStatement($insert, [self::ACCOUNT_ID, $sportId, $timestamp]);
            $ids[] = (int) $this->DB->lastInsertId();
        }

        $results = new SearchResults($this->DB, new RunalyzeConfigurationList(new FakeTranslator()), self::ACCOUNT_ID, $this->databasePrefix, [
            'send-to-multi-editor' => '1',
            'sportid' => $sportId,
            'search-sort-order' => $order,
        ], new FakeTranslator(), $this->clock->now()->getTimestamp());

        $this->assertSame($ascending ? $ids : array_reverse($ids), $results->getIdsForMultiEditor());
    }

    /**
     * @return iterable<string, array{string|list<string>|null, bool}>
     */
    public static function sortDirections(): iterable
    {
        yield 'ascending' => ['ASC', true];
        yield 'case-insensitive ascending' => [' asc ', true];
        yield 'descending' => ['DESC', false];
        yield 'missing direction' => [null, false];
        yield 'unrecognized direction' => ['unknown', false];
        yield 'array input' => [['ASC'], false];
    }

    /**
     * @param list<string>|string|null $sortBy
     * @param list<int> $expected
     */
    #[DataProvider('sortFields')]
    public function testSortFieldControlsOrderAndExcludedValues(string|array|null $sortBy, array $expected): void
    {
        $sportId = 765432;
        $insert = 'INSERT INTO `' . $this->databasePrefix . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`, `temperature`) VALUES (?, ?, ?, ?, ?, ?)';
        $ids = [];
        foreach ([[1400, 5, null], [900, 3, 11], [600, 0, 20]] as $i => [$duration, $distance, $temperature]) {
            $this->DB->executeStatement($insert, [self::ACCOUNT_ID, $sportId, 1700000000 + $i, $duration, $distance, $temperature]);
            $ids[] = (int) $this->DB->lastInsertId();
        }

        $results = new SearchResults($this->DB, new RunalyzeConfigurationList(new FakeTranslator()), self::ACCOUNT_ID, $this->databasePrefix, [
            'send-to-multi-editor' => '1',
            'sportid' => $sportId,
            'search-sort-by' => $sortBy,
        ], new FakeTranslator(), $this->clock->now()->getTimestamp());

        $this->assertSame(array_map(fn (int $index): int => $ids[$index], $expected), $results->getIdsForMultiEditor());
    }

    /**
     * @return iterable<string, array{string|list<string>|null, list<int>}>
     */
    public static function sortFields(): iterable
    {
        yield 'distance excludes zero' => ['distance', [0, 1]];
        yield 'temperature excludes null' => ['temperature', [2, 1]];
        yield 'pace excludes zero distance' => ['pace', [1, 0]];
        yield 'missing field defaults to time' => [null, [2, 1, 0]];
        yield 'unknown field defaults to time' => ['unknown', [2, 1, 0]];
        yield 'array defaults to time' => [['distance'], [2, 1, 0]];
    }

    public function testVo2maxFilterAndSortUseTheAccountConfiguration(): void
    {
        $sportId = 765432;
        $insert = 'INSERT INTO `' . $this->databasePrefix . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`, `vo2max`, `vo2max_with_elevation`) VALUES (?, ?, ?, 1500, 5, ?, ?)';
        $ids = [];
        foreach ([[45, 55], [52, 0], [39, 60]] as $i => [$vo2max, $withElevation]) {
            $this->DB->executeStatement($insert, [self::ACCOUNT_ID, $sportId, 1700000000 + $i, $vo2max, $withElevation]);
            $ids[] = (int) $this->DB->lastInsertId();
        }

        $configuration = new RunalyzeConfigurationList(new FakeTranslator());
        $configuration->mergeWith([
            'vo2max.VO2MAX_MANUAL_CORRECTOR' => '1.25',
            'vo2max.VO2MAX_USE_CORRECTION_FOR_ELEVATION' => 'true',
        ]);

        $results = new SearchResults($this->DB, $configuration, self::ACCOUNT_ID, $this->databasePrefix, [
            'send-to-multi-editor' => '1',
            'sportid' => $sportId,
            'vo2max' => '50',
            'opt' => [
                'vo2max' => 'ge',
            ],
            'search-sort-by' => 'vo2max',
        ], new FakeTranslator(), $this->clock->now()->getTimestamp());

        $this->assertSame([$ids[0], $ids[1]], $results->getIdsForMultiEditor());
    }

    public function testTextFiltersPreserveQuotesAndWildcardsWithoutMatchingOtherAccounts(): void
    {
        $insert = 'INSERT INTO `' . $this->databasePrefix . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`, `title`) VALUES (?, 765432, ?, 1500, 5, ?)';
        $title = 'Runner\'s "tempo" session';
        $this->DB->executeStatement($insert, [self::ACCOUNT_ID, 1700000000, $title]);
        $id = (int) $this->DB->lastInsertId();
        $this->DB->executeStatement($insert, [self::ACCOUNT_ID, 1700000001, 'Easy run']);
        $this->DB->executeStatement($insert, [self::OTHER_ACCOUNT_ID, 1700000002, $title]);

        $this->assertSame([$id], $this->searchIds([
            'title' => $title,
            'opt' => [
                'title' => 'eq',
            ],
        ]));
        $this->assertSame([$id], $this->searchIds([
            'title' => "Runner's%tempo",
            'opt' => [
                'title' => 'like',
            ],
        ]));
        $this->assertSame([], $this->searchIds([
            'title' => '" OR 1=1 -- ',
            'opt' => [
                'title' => 'like',
            ],
        ]));
    }

    public function testDecimalAndListFiltersCanBeCombined(): void
    {
        $insert = 'INSERT INTO `' . $this->databasePrefix . 'training`
            (`accountid`, `sportid`, `typeid`, `time`, `s`, `distance`) VALUES (?, 765432, ?, ?, 1500, ?)';
        $ids = [];
        foreach ([[11, 1.25], [12, 1.75], [13, 2.10]] as $i => [$typeId, $distance]) {
            $this->DB->executeStatement($insert, [self::ACCOUNT_ID, $typeId, 1700000000 + $i, $distance]);
            $ids[] = (int) $this->DB->lastInsertId();
        }
        $this->DB->executeStatement($insert, [self::OTHER_ACCOUNT_ID, 12, 1700000003, 1.75]);

        $this->assertSame([$ids[2], $ids[1]], $this->searchIds([
            'distance' => '1,5',
            'typeid' => [12, 13],
            'opt' => [
                'distance' => 'ge',
            ],
        ]));
        $this->assertSame([$ids[1]], $this->searchIds([
            'distance' => '1,75',
            'opt' => [
                'distance' => 'eq',
            ],
        ]));
        $this->assertSame([], $this->searchIds([
            'typeid' => [],
        ]));
    }

    public function testNumericThresholdsUseAccountUnits(): void
    {
        $insert = 'INSERT INTO `' . $this->databasePrefix . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`, `elevation`, `stride_length`, `temperature`, `wind_speed`, `kcal`) VALUES (?, 765432, ?, 1500, ?, ?, ?, ?, ?, ?)';
        $this->DB->executeStatement($insert, [self::ACCOUNT_ID, 1700000000, 1.61, 100, 100, 20, 16, 100]);
        $matchingId = (int) $this->DB->lastInsertId();
        $this->DB->executeStatement($insert, [self::ACCOUNT_ID, 1700000001, 1.59, 99, 99, 19, 15, 99]);
        $this->DB->executeStatement($insert, [self::OTHER_ACCOUNT_ID, 1700000002, 1.61, 100, 100, 20, 16, 100]);

        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'general.TEMPERATURE_UNIT' => '°F',
            'general.ENERGY_UNIT' => 'kJ',
        ]);

        foreach ([
            'distance' => '1',
            'elevation' => '328,08',
            'stride_length' => '3,28',
            'temperature' => '68',
            'wind_speed' => '9,9',
            'kcal' => '418,68',
        ] as $key => $value) {
            $this->assertSame([$matchingId], $this->searchIds([
                $key => $value,
                'opt' => [
                    $key => 'ge',
                ],
            ], $configuration), $key);
        }
    }

    public function testAssociationFiltersDoNotDuplicateActivitiesOrCountOtherAccounts(): void
    {
        $insert = 'INSERT INTO `' . $this->databasePrefix . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`) VALUES (?, 765432, ?, 1500, 5)';
        $this->DB->executeStatement($insert, [self::ACCOUNT_ID, 1700000000]);
        $matchingId = (int) $this->DB->lastInsertId();
        $this->DB->executeStatement($insert, [self::ACCOUNT_ID, 1700000001]);
        $equipmentOnlyId = (int) $this->DB->lastInsertId();
        $this->DB->executeStatement($insert, [self::OTHER_ACCOUNT_ID, 1700000002]);
        $otherActivityId = (int) $this->DB->lastInsertId();

        $this->DB->insert($this->databasePrefix . 'equipment_type', [
            'accountid' => self::ACCOUNT_ID,
            'name' => 'Search regression equipment type',
        ]);
        $equipmentType = (int) $this->DB->lastInsertId();
        $equipmentIds = [];
        $tagIds = [];
        foreach (['First', 'Second'] as $name) {
            $this->DB->insert($this->databasePrefix . 'equipment', [
                'accountid' => self::ACCOUNT_ID,
                'typeid' => $equipmentType,
                'name' => $name . ' search equipment',
                'notes' => '',
            ]);
            $equipmentId = (int) $this->DB->lastInsertId();
            $equipmentIds[] = $equipmentId;
            foreach ([$matchingId, $equipmentOnlyId, $otherActivityId] as $activityId) {
                $this->DB->insert($this->databasePrefix . 'activity_equipment', [
                    'activityid' => $activityId,
                    'equipmentid' => $equipmentId,
                ]);
            }

            $this->DB->insert($this->databasePrefix . 'tag', [
                'accountid' => self::ACCOUNT_ID,
                'tag' => $name . ' search tag',
            ]);
            $tagId = (int) $this->DB->lastInsertId();
            $tagIds[] = $tagId;
            foreach ([$matchingId, $otherActivityId] as $activityId) {
                $this->DB->insert($this->databasePrefix . 'activity_tag', [
                    'activityid' => $activityId,
                    'tagid' => $tagId,
                ]);
            }
        }

        $filters = [
            'send-to-multi-editor' => '1',
            'sportid' => 765432,
            'equipmentid' => $equipmentIds,
            'tagid' => $tagIds,
        ];
        $results = new SearchResults($this->DB, new RunalyzeConfigurationList(new FakeTranslator()), self::ACCOUNT_ID, $this->databasePrefix, $filters, new FakeTranslator(), $this->clock->now()->getTimestamp());

        $this->assertSame([$matchingId], $results->getIdsForMultiEditor());
        $this->assertSame(1, new ReflectionProperty(SearchResults::class, 'totalNumberOfTrainings')->getValue($results));
        $this->assertSame([$matchingId], $this->searchIds([
            'equipmentid' => $equipmentIds[0],
            'tagid' => $tagIds[0],
        ]));
        $this->assertSame([$equipmentOnlyId, $matchingId], $this->searchIds([
            'equipmentid' => $equipmentIds,
        ]));
        $this->assertSame([], $this->searchIds([
            'equipmentid' => [],
        ]));
        $this->assertSame([], $this->searchIds([
            'tagid' => [],
        ]));
    }

    #[Group('requiresSqlite')]
    public function testExplicitTablePrefixIsUsedForRaceAndAssociationFilters(): void
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        try {
            $connection->executeStatement('CREATE TABLE custom_dataset (accountid INTEGER, keyid INTEGER, active INTEGER, style TEXT, privacy INTEGER, position INTEGER)');
            $connection->executeStatement('CREATE TABLE custom_training (id INTEGER PRIMARY KEY, accountid INTEGER, sportid INTEGER, time INTEGER)');
            $connection->executeStatement('CREATE TABLE custom_raceresult (activity_id INTEGER)');
            $connection->executeStatement('CREATE TABLE custom_activity_tag (activityid INTEGER, tagid INTEGER)');
            $connection->executeStatement('CREATE TABLE custom_activity_equipment (activityid INTEGER, equipmentid INTEGER)');
            $midnight = new DateTimeImmutable('2024-03-31 00:00 UTC')->getTimestamp();
            $connection->executeStatement('INSERT INTO custom_training VALUES (1, 1, 10, ?), (2, 2, 10, ?), (3, 1, 10, ?), (4, 1, 10, ?), (5, 1, 10, ?), (6, 1, 10, ?)', [$midnight, $midnight, $midnight, $midnight + 86401, $midnight, $midnight]);
            $connection->executeStatement('INSERT INTO custom_raceresult VALUES (1), (2), (4), (5), (6)');
            $connection->executeStatement('INSERT INTO custom_activity_tag VALUES (1, 7), (2, 7), (3, 7), (4, 7), (6, 7)');
            $connection->executeStatement('INSERT INTO custom_activity_equipment VALUES (1, 8), (2, 8), (3, 8), (4, 8), (5, 8)');

            $translator = new FakeTranslator();
            $results = new SearchResults($connection, new RunalyzeConfigurationList($translator), 1, 'custom_', [
                'send-to-multi-editor' => '1',
                'sportid' => 10,
                'is_race' => '1',
                'tagid' => 7,
                'equipmentid' => 8,
                'date-from' => '31.3.2024',
                'date-to' => '31.3.2024',
            ], $translator, $this->clock->now()->getTimestamp());

            $this->assertSame([1], $results->getIdsForMultiEditor());
        } finally {
            $connection->close();
        }
    }

    #[TestWith([-1, 1])]
    #[TestWith([2, 2])]
    #[TestWith([5, 2])]
    #[TestWith([PHP_INT_MAX, 2])]
    public function testRequestedPageIsLimitedToTheAvailablePages(int $requestedPage, int $expectedPage): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->DB->insert($this->databasePrefix . 'training', [
                'accountid' => self::ACCOUNT_ID,
                'sportid' => 765432,
                'time' => 1_700_000_000 + $i,
                's' => 600,
            ]);
        }

        $translator = new FakeTranslator();
        $data = new SearchResults(
            $this->DB,
            new RunalyzeConfigurationList($translator),
            self::ACCOUNT_ID,
            $this->databasePrefix,
            [
                'sportid' => 765432,
                'resultsPerPage' => 2,
            ],
            $translator,
            $this->clock->now()->getTimestamp(),
            $requestedPage
        )->templateData();

        $this->assertSame($expectedPage, $data['page']);
        $this->assertCount(2, $data['rows']);
        $this->assertSame($expectedPage < 2, $data['showNext']);
    }

    public function testWeatherCreditsUseOnlyActivitiesOnTheCurrentSearchPage(): void
    {
        $this->DB->insert($this->databasePrefix . 'dataset', [
            'accountid' => self::ACCOUNT_ID,
            'keyid' => DatasetKey::Temperature->value,
        ]);
        foreach ([WeatherSource::MeteostatNet, WeatherSource::MeteostatNet, WeatherSource::OpenMeteo, WeatherSource::OpenMeteo] as $i => $source) {
            $this->DB->insert($this->databasePrefix . 'training', [
                'accountid' => self::ACCOUNT_ID,
                'sportid' => 765432,
                'time' => 1_700_000_000 + $i,
                's' => 600,
                'temperature' => 12,
                'weather_source' => $source->value,
            ]);
        }

        $translator = new FakeTranslator();
        $credits = [];
        foreach ([1, 2] as $page) {
            $data = new SearchResults($this->DB, new RunalyzeConfigurationList($translator), self::ACCOUNT_ID, $this->databasePrefix, [
                'sportid' => 765432,
                'resultsPerPage' => 2,
            ], $translator, $this->clock->now()->getTimestamp(), $page)->templateData();
            $this->assertCount(2, $data['rows']);
            $credits[] = (string) $data['weatherAttribution'];
        }

        $this->assertSame(1, substr_count(implode(' ', $credits), 'href="https://open-meteo.com/"'));
        $this->assertSame(1, substr_count(implode(' ', $credits), 'href="https://meteostat.net/"'));
        $this->assertNotSame($credits[0], $credits[1]);
    }

    public function testOnlySelectedValuesAreVisibleAtFirstGlance(): void
    {
        $translator = new FakeTranslator();
        $data = new SearchResults($this->DB, new RunalyzeConfigurationList($translator), self::ACCOUNT_ID, $this->databasePrefix, [
            'sportid' => 765432,
        ], $translator, $this->clock->now()->getTimestamp())->templateData();

        $visibleColumns = array_filter($data['columnLabels'], static fn (array $column): bool => $column['position'] !== null);
        usort($visibleColumns, static fn (array $first, array $second): int => $first['position'] <=> $second['position']);

        $this->assertSame(array_map(
            static fn (DatasetKey $key): string => $key->column($translator)->label(),
            [
                DatasetKey::Setting,
                DatasetKey::Sport,
                DatasetKey::Title,
                DatasetKey::Distance,
                DatasetKey::Duration,
                DatasetKey::Pace,
                DatasetKey::Elevation,
                DatasetKey::Energy,
                DatasetKey::HeartrateAverage,
                DatasetKey::VO2maxIcon,
                DatasetKey::VO2maxValue,
                DatasetKey::Trimp,
            ]
        ), array_column($visibleColumns, 'label'));
        $this->assertGreaterThan(50, count($data['columnLabels']));
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<int>
     */
    private function searchIds(array $filters, ?RunalyzeConfigurationList $configuration = null): array
    {
        $translator = new FakeTranslator();

        return new SearchResults(
            $this->DB,
            $configuration ?? new RunalyzeConfigurationList($translator),
            self::ACCOUNT_ID,
            $this->databasePrefix,
            $filters + [
                'send-to-multi-editor' => '1',
                'sportid' => 765432,
            ],
            $translator,
            $this->clock->now()->getTimestamp()
        )->getIdsForMultiEditor();
    }
}
