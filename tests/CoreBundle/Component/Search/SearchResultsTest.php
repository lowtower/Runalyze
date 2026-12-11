<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Search;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchResults;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
#[Group('dependsOnOldDatabase')]
final class SearchResultsTest extends KernelTestCase
{
    private const int ACCOUNT_ID = 1;

    private Connection $DB;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $this->DB = $connection;
        $this->DB->beginTransaction();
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
        $statement = 'INSERT INTO `' . PREFIX . 'training`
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
            $results = new SearchResults($this->DB, new RunalyzeConfigurationList(new FakeTranslator()), self::ACCOUNT_ID, $filters, new FakeTranslator());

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
        $startOfDst = gmmktime(0, 0, 0, 3, 31, 2024);
        yield 'date across daylight saving time' => ['31.3.24', '31.3.2024', $startOfDst, true];
        yield 'omitted year' => ['1.1.', '1.1.', gmmktime(0, 0, 0, 1, 1, (int) date('Y')), true];
        yield 'reversed range' => ['1.4.2024', '31.3.2024', $startOfDst, false];
        yield 'impossible calendar date' => ['31.3.2024', '31.4.2024', $startOfDst, false];
        yield 'array input' => [['31.3.2024'], '31.3.2024', $startOfDst, false];
        yield 'future range end' => ['31.3.2024', '31.3.' . ((int) date('Y') + 1), $startOfDst, false];
    }

    /**
     * @param array<int, string>|string $sportFilter
     * @param list<int> $expected
     */
    #[DataProvider('sportFilters')]
    public function testSportFilterAcceptsSingleAndMultipleIds(string|array $sportFilter, array $expected): void
    {
        $insert = 'INSERT INTO `' . PREFIX . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`) VALUES (?, ?, ?, 1500, 5)';
        $ids = [];
        foreach ([765432, 765433, 765434] as $index => $sportId) {
            $this->DB->executeStatement($insert, [self::ACCOUNT_ID, $sportId, 1700000000 + $index]);
            $ids[] = (int) $this->DB->lastInsertId();
        }

        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator);
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $results = new SearchResults($this->DB, $configuration, self::ACCOUNT_ID, [
                'send-to-multi-editor' => '1',
                'sportid' => $sportFilter,
            ], $translator);

            $this->assertSame(array_map(fn (int $index): int => $ids[$index], $expected), $results->getIdsForMultiEditor());
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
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
        $insert = 'INSERT INTO `' . PREFIX . 'training`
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

        $this->assertSame([$slower, $faster], new SearchResults($this->DB, $configuration, self::ACCOUNT_ID, $filters, new FakeTranslator())->getIdsForMultiEditor());

        $filters['opt']['pace'] = 'gt';
        $this->assertSame([$slower], new SearchResults($this->DB, $configuration, self::ACCOUNT_ID, $filters, new FakeTranslator())->getIdsForMultiEditor());
    }

    public function testGradientFilterAcceptsDecimalCommaAndRequiresDistanceAndElevation(): void
    {
        $sportId = 765432;
        $insert = 'INSERT INTO `' . PREFIX . 'training`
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

        $results = new SearchResults($this->DB, $configuration, self::ACCOUNT_ID, $filters, new FakeTranslator());
        $this->assertSame([$ids[0]], $results->getIdsForMultiEditor());

        $filters['gradient'] = '0';
        $results = new SearchResults($this->DB, $configuration, self::ACCOUNT_ID, $filters, new FakeTranslator());
        $this->assertSame([$ids[1], $ids[0]], $results->getIdsForMultiEditor());
    }

    /**
     * @param string|list<string>|null $order
     */
    #[DataProvider('sortDirections')]
    public function testSortDirectionUsesSupportedValues(string|array|null $order, bool $ascending): void
    {
        $sportId = 765432;
        $insert = 'INSERT INTO `' . PREFIX . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`) VALUES (?, ?, ?, 1500, 5)';
        $ids = [];
        foreach ([1700000000, 1700000001] as $timestamp) {
            $this->DB->executeStatement($insert, [self::ACCOUNT_ID, $sportId, $timestamp]);
            $ids[] = (int) $this->DB->lastInsertId();
        }

        $results = new SearchResults($this->DB, new RunalyzeConfigurationList(new FakeTranslator()), self::ACCOUNT_ID, [
            'send-to-multi-editor' => '1',
            'sportid' => $sportId,
            'search-sort-order' => $order,
        ], new FakeTranslator());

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
        $insert = 'INSERT INTO `' . PREFIX . 'training`
            (`accountid`, `sportid`, `time`, `s`, `distance`, `temperature`) VALUES (?, ?, ?, ?, ?, ?)';
        $ids = [];
        foreach ([[1400, 5, null], [900, 3, 11], [600, 0, 20]] as $i => [$duration, $distance, $temperature]) {
            $this->DB->executeStatement($insert, [self::ACCOUNT_ID, $sportId, 1700000000 + $i, $duration, $distance, $temperature]);
            $ids[] = (int) $this->DB->lastInsertId();
        }

        $results = new SearchResults($this->DB, new RunalyzeConfigurationList(new FakeTranslator()), self::ACCOUNT_ID, [
            'send-to-multi-editor' => '1',
            'sportid' => $sportId,
            'search-sort-by' => $sortBy,
        ], new FakeTranslator());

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
        $insert = 'INSERT INTO `' . PREFIX . 'training`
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

        $results = new SearchResults($this->DB, $configuration, self::ACCOUNT_ID, [
            'send-to-multi-editor' => '1',
            'sportid' => $sportId,
            'vo2max' => '50',
            'opt' => [
                'vo2max' => 'ge',
            ],
            'search-sort-by' => 'vo2max',
        ], new FakeTranslator());

        $this->assertSame([$ids[0], $ids[1]], $results->getIdsForMultiEditor());
    }
}
