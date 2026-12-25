<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Dashboard;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DataBrowserView;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfigurationLoader;
use Runalyze\Bundle\CoreBundle\Component\Html\ActionIcon;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DataBrowserFactory;
use Runalyze\Dataset\Keys;
use Runalyze\Parameter\Application\Timezone;
use Runalyze\Profile\View\DatasetPrivacyProfile;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[Group('default')]
final class DataBrowserFactoryTest extends TestCase
{
    public function testUnpersistedAccountIsRejectedBeforeLoadingConfiguration(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('fetchAllAssociative');
        $configurationManager = $this->createMock(ConfigurationManager::class);
        $configurationManager->expects($this->never())->method('getList');

        $translator = new FakeTranslator();
        $factory = new DataBrowserFactory(
            $connection,
            new DatasetConfigurationLoader($connection, $translator, 'custom_'),
            $configurationManager,
            $translator,
            'custom_',
            new MockClock('2026-12-31 23:30:00 UTC')
        );

        $this->expectException(InvalidArgumentException::class);
        $factory->create(new Account(1_700_000_000), []);
    }

    public function testPrivateBrowserUsesExplicitPreferencesWithoutDatabaseServices(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturnCallback(static fn (string $sql): array => str_contains($sql, 'FROM `custom_dataset`') ? [[
            'keyid' => Keys::SPORT,
            'active' => 1,
            'style' => '',
            'privacy' => DatasetPrivacyProfile::PUBLIC_KEY,
        ]] : []);
        $factory = $this->factory($connection, [
            'data-browser.DB_SHOW_DATASET_LABELS' => 'false',
            'data-browser.DB_REVERSE_MODE' => 'true',
            'data-browser.DB_SHOW_CREATELINK_FOR_DAYS' => 'true',
            'general.WEEK_START' => '0',
        ]);

        $browser = $factory->create($this->account(), [
            'start' => new DateTimeImmutable('2020-01-12 00:00 UTC')->getTimestamp(),
            'end' => new DateTimeImmutable('2020-01-14 23:59:59 UTC')->getTimestamp(),
        ]);
        $this->assertSame(DataBrowserView::class, $browser::class);
        $data = $browser->templateData();

        $this->assertFalse($data['show_labels']);
        $this->assertTrue($data['all_days_empty']);
        $this->assertSame(2, $data['additional_columns']);
        $this->assertCount(3, $data['days']);
        $this->assertStringStartsWith('14.01.', (string) $data['days'][0]['date_html']);
        $this->assertStringStartsWith('12.01.', (string) $data['days'][2]['date_html']);
        $this->assertStringContainsString('activity/new?date=14.01.2020', (string) $data['days'][0]['date_html']);
        $this->assertStringContainsString('start=' . new DateTimeImmutable('2020-01-12 00:00 UTC')->getTimestamp() . '&amp;end=' . new DateTimeImmutable('2020-01-18 23:59:59 UTC')->getTimestamp(), (string) $data['title']);
        $this->assertStringContainsString('id="calendar-link"', (string) $data['navigation_links']);
        $this->assertCount(3, $data['icon_links']);
    }

    public function testSharedBrowserRendersPublicLinksAndReadOnlyPrivateRows(): void
    {
        $start = new DateTimeImmutable('2020-01-12 00:00 UTC')->getTimestamp();
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturnCallback(static function (string $sql) use ($start): array {
            $sport = [
                'id' => 7,
                'name' => 'Running',
                'img' => 'fa-running',
            ];
            $publicActivity = [
                'id' => 42,
                'sportid' => 7,
                'typeid' => 0,
                'time' => $start + 3600,
                's' => 1800,
                'is_public' => 1,
            ];
            $privateActivity = [
                ...$publicActivity,
                'id' => 43,
                'time' => $start + 86400 + 3600,
                'is_public' => 0,
            ];
            $onlyPublic = str_contains($sql, 'AND `t`.`is_public` = 1');

            return match (true) {
                str_contains($sql, 'FROM `custom_dataset`') => [
                    [
                        'keyid' => Keys::SPORT,
                        'active' => 1,
                        'style' => '',
                        'privacy' => DatasetPrivacyProfile::PUBLIC_KEY,
                    ],
                    [
                        'keyid' => Keys::TITLE,
                        'active' => 1,
                        'style' => '',
                        'privacy' => DatasetPrivacyProfile::PRIVATE_KEY,
                    ],
                ],
                str_contains($sql, 'SELECT id, name, img'), str_contains($sql, 'SELECT * FROM `custom_sport`') => [$sport],
                str_contains($sql, 'SELECT `t`.`id`, `t`.`time`') => $onlyPublic ? [$publicActivity] : [$publicActivity, $privateActivity],
                str_contains($sql, 'SELECT `time`, `sportid`') => [[
                    'time' => $start + 3600,
                    'sportid' => 7,
                    'num' => $onlyPublic ? 1 : 2,
                ]],
                default => [],
            };
        });
        $factory = $this->factory($connection, [
            'data-browser.DB_SHOW_ACTIVE_DAYS_ONLY' => 'true',
            'data-browser.DB_REVERSE_MODE' => 'true',
            'data-browser.DB_SHOW_CREATELINK_FOR_DAYS' => 'true',
            'general.WEEK_START' => '0',
        ]);
        $query = [
            'start' => $start,
            'end' => $start + 7 * 86400 - 1,
        ];
        $account = $this->account();
        $athleteUrl = '/runalyze/athlete/owner';
        $routes = new RouteCollection();
        $routes->add('shared-activity', new Route('/shared/{activityHash}'));

        $urls = new SharedActivityUrlGenerator(new UrlGenerator($routes, new RequestContext('/runalyze', 'GET', 'example.test', 'https')));

        $data = $factory->create($account, $query, $athleteUrl)->templateData($urls);

        $this->assertSame(3, $data['additional_columns']);
        $this->assertTrue($data['show_active_days_only']);
        $this->assertFalse($data['all_days_empty']);
        $this->assertCount(1, $data['days']);
        $this->assertStringContainsString('https://example.test/runalyze/shared/' . base_convert('42', 10, 35), (string) $data['days'][0]['row_attributes']);
        $this->assertSame('<td class="link">' . ActionIcon::ADD_GREEN . '</td>', $data['days'][0]['additional_columns_html']);
        $this->assertStringNotContainsString('activity/new', (string) $data['days'][0]['date_html']);
        $this->assertSame('<small>1x</small> Running', $data['summary_rows'][0]['label_html']);
        $this->assertStringNotContainsString('Title', (string) $data['column_labels_html']);
        $this->assertStringNotContainsString('id="calendar-link"', (string) $data['navigation_links']);
        $this->assertCount(2, $data['icon_links']);
        $this->assertStringContainsString($athleteUrl . '?type=week', (string) $data['icon_links'][1]);

        $all = $factory->create($account, $query, $athleteUrl, true)->templateData($urls);

        $this->assertCount(2, $all['days']);
        $this->assertStringStartsWith('13.01.', (string) $all['days'][0]['date_html']);
        $this->assertSame('', $all['days'][0]['row_attributes']);
        $this->assertSame('<td></td>', $all['days'][0]['additional_columns_html']);
        $this->assertStringContainsString('data-runalyze-training-id="42"', (string) $all['days'][1]['row_attributes']);
        $this->assertSame('<small>2x</small> Running', $all['summary_rows'][0]['label_html']);
    }

    #[DataProvider('ownerCalendarDates')]
    public function testSharedBrowserUsesTheOwnersCalendarAtNewYear(int $timezone, string $start, string $end, string $today, string $otherDay, string $year): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([]);
        $factory = $this->factory($connection, []);
        $account = $this->account($timezone);
        $browser = $factory->create($account, [], '/athlete/owner');

        $this->assertSame(strtotime($start . ' UTC'), $browser->getTimestampStart());
        $this->assertSame(strtotime($end . ' UTC'), $browser->getTimestampEnd());
        $this->assertStringContainsString('<strong>', $browser->dateString(new DateTimeImmutable($today . ' UTC')->getTimestamp()));
        $this->assertStringNotContainsString('<strong>', $browser->dateString(new DateTimeImmutable($otherDay . ' UTC')->getTimestamp()));
        $this->assertStringContainsString('>' . $year . '</a>', $browser->yearLinksData()[0]['link_html']);
    }

    /**
     * @return iterable<string, array{int, string, string, string, string, string}>
     */
    public static function ownerCalendarDates(): iterable
    {
        yield 'Berlin already in January' => [Timezone::BERLIN, '2027-01-01', '2027-01-31 23:59:59', '2027-01-01', '2026-12-31', '2027'];
        yield 'New York still in December' => [Timezone::NEW_YORK, '2026-12-01', '2026-12-31 23:59:59', '2026-12-31', '2027-01-01', '2026'];
        yield 'invalid timezone falls back to UTC' => [-1, '2026-12-01', '2026-12-31 23:59:59', '2026-12-31', '2027-01-01', '2026'];
    }

    #[DataProvider('ownerCalendarDates')]
    public function testPrivateMonthUsesTheAccountsCalendarAtNewYear(int $timezone, string $start, string $end, string $today, string $otherDay, string $year): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([]);
        $factory = $this->factory($connection, [
            'data-browser.DB_DISPLAY_MODE' => 'month',
            'data-browser.DB_SHOW_CREATELINK_FOR_DAYS' => 'true',
        ]);
        $browser = $factory->create($this->account($timezone), []);

        $this->assertSame(strtotime($start . ' UTC'), $browser->getTimestampStart());
        $this->assertSame(strtotime($end . ' UTC'), $browser->getTimestampEnd());
        $todayTimestamp = (int) strtotime($today . ' UTC');
        $this->assertStringContainsString('<strong>', $browser->dateString($todayTimestamp));
        $this->assertStringNotContainsString('<strong>', $browser->dateString((int) strtotime($otherDay . ' UTC')));
        $this->assertStringContainsString('activity/new?date=' . gmdate('d.m.Y', $todayTimestamp), $browser->dateString($todayTimestamp));
        $this->assertStringContainsString('activity/new?date=' . gmdate('d.m.Y', $todayTimestamp - 86400), $browser->dateString($todayTimestamp - 86400));
        $this->assertStringNotContainsString('activity/new', $browser->dateString($todayTimestamp + 86400));
        $this->assertStringContainsString('opacity:.25;', $browser->dateString($todayTimestamp + 86400));
        $this->assertStringContainsString('>' . $year . '</a>', $browser->yearLinksData()[0]['link_html']);
    }

    #[DataProvider('weekBoundaryDates')]
    public function testPrivateWeekUsesTheAccountLocalDateAndConfiguredWeekStart(int $timezone, int $weekStart, string $start, string $end, int $week): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([]);
        $factory = $this->factory($connection, [
            'general.WEEK_START' => (string) $weekStart,
        ], new MockClock('2023-12-31 12:30:00 UTC'));
        $account = $this->account($timezone);
        $browser = $factory->create($account, []);

        $expectedStart = (int) strtotime($start . ' UTC');
        $expectedEnd = (int) strtotime($end . ' UTC');
        $this->assertSame($expectedStart, $browser->getTimestampStart());
        $this->assertSame($expectedEnd, $browser->getTimestampEnd());
        $this->assertStringContainsString($week . '. week', $browser->title());
        $this->assertStringContainsString('start=' . $expectedStart . '&amp;end=' . $expectedEnd, $browser->title());

        $incompleteRange = $factory->create($account, [
            'start' => 1,
        ]);
        $this->assertSame($expectedStart, $incompleteRange->getTimestampStart());
        $this->assertSame($expectedEnd, $incompleteRange->getTimestampEnd());
    }

    /**
     * @return iterable<string, array{int, int, string, string, int}>
     */
    public static function weekBoundaryDates(): iterable
    {
        yield 'Auckland Monday' => [Timezone::AUCKLAND, WeekStart::MONDAY, '2024-01-01', '2024-01-07 23:59:59', 1];
        yield 'Los Angeles Monday' => [Timezone::LOS_ANGELES, WeekStart::MONDAY, '2023-12-25', '2023-12-31 23:59:59', 52];
        yield 'Auckland Sunday' => [Timezone::AUCKLAND, WeekStart::SUNDAY, '2023-12-31', '2024-01-06 23:59:59', 1];
        yield 'Los Angeles Sunday' => [Timezone::LOS_ANGELES, WeekStart::SUNDAY, '2023-12-31', '2024-01-06 23:59:59', 1];
    }

    #[DataProvider('invalidTimeRanges')]
    public function testInvalidTimeRangeFallsBackToTheCurrentMonth(mixed $start, mixed $end): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([]);
        $browser = $this->factory($connection, [])->create($this->account(), [
            'start' => $start,
            'end' => $end,
        ], '/athlete/owner');

        $this->assertSame(strtotime('2026-12-01 UTC'), $browser->getTimestampStart());
        $this->assertSame(strtotime('2026-12-31 23:59:59 UTC'), $browser->getTimestampEnd());
        $this->assertSame(31, $browser->getDayCount());
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function invalidTimeRanges(): iterable
    {
        yield 'link to today' => ['0', '0'];
        yield 'missing end' => ['1577836800', null];
        yield 'end before start' => ['1577836800', '1577750400'];
        yield 'negative start' => ['-86400', '86399'];
        yield 'too long' => ['0', '4102444799'];
        yield 'after the supported dates' => ['4102444800', '4102531199'];
        yield 'larger than an integer' => ['1577836800', '99999999999999999999'];
        yield 'arrays' => [['0'], ['1']];
    }

    #[DataProvider('timeRangesWithActivityOnTheLastDay')]
    public function testActivitiesAreListedOnTheirDayForAnyTimeOfTheRange(string $start, string $end, string $activity, int $expectedDays): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturnCallback(static fn (string $sql): array => str_contains($sql, 'ORDER BY `time` ASC') ? [[
            'id' => 42,
            'sportid' => 7,
            'typeid' => 0,
            'time' => strtotime($activity . ' UTC'),
        ]] : []);
        $days = $this->factory($connection, [])->create($this->account(), [
            'start' => (string) strtotime($start . ' UTC'),
            'end' => (string) strtotime($end . ' UTC'),
        ])->getDays();

        $this->assertCount($expectedDays, $days);
        $this->assertSame(strtotime($activity . ' UTC midnight'), $days[$expectedDays - 1]['date']);
        $this->assertCount(1, $days[$expectedDays - 1]['trainings']);
    }

    /**
     * @return iterable<string, array{string, string, string, int}>
     */
    public static function timeRangesWithActivityOnTheLastDay(): iterable
    {
        yield 'full days' => ['2020-01-12 00:00:00', '2020-01-14 23:59:59', '2020-01-14 23:59:59', 3];
        yield 'start and end at noon' => ['2020-01-12 12:00:00', '2020-01-13 12:00:00', '2020-01-13 08:00:00', 2];
        yield 'end at midnight' => ['2020-01-12 00:00:00', '2020-01-13 00:00:00', '2020-01-13 00:00:00', 2];
        yield 'start of the unix epoch' => ['1970-01-01 00:00:00', '1970-01-02 23:59:59', '1970-01-02 08:00:00', 2];
    }

    private function account(int $timezone = Timezone::UTC): Account
    {
        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(1);
        $account->method('getTimezone')->willReturn($timezone);

        return $account;
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function factory(Connection $connection, array $variables, ?ClockInterface $clock = null): DataBrowserFactory
    {
        $translator = new FakeTranslator();
        $manager = $this->createStub(ConfigurationManager::class);
        $manager->method('getList')->willReturn(new RunalyzeConfigurationList($translator, $variables));

        return new DataBrowserFactory(
            $connection,
            new DatasetConfigurationLoader($connection, $translator, 'custom_'),
            $manager,
            $translator,
            'custom_',
            $clock ?? new MockClock('2026-12-31 23:30:00 UTC')
        );
    }
}
