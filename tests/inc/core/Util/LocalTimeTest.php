<?php

declare(strict_types=1);

namespace Runalyze\Util;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class LocalTimeTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var string
     */
    protected $DefaultTimezone;

    protected function setUp(): void
    {
        parent::setUp();

        $this->DefaultTimezone = getenv('TEST_TIMEZONE') ?: 'Europe/Berlin';

        // Let's use Europe/Moscow as there's no summer/winter time. It's always +03:00
        date_default_timezone_set('Europe/Moscow');
    }

    protected function tearDown(): void
    {
        putenv('TZ=' . $this->DefaultTimezone);
        date_default_timezone_set($this->DefaultTimezone);

        parent::tearDown();
    }

    public function testInvalidParameterForConstructor(): void
    {
        $this->expectException(\TypeError::class);
        // @phpstan-ignore argument.type (Intentionally invalid timestamp to verify type enforcement.)
        new LocalTime('invalid');
    }

    public function testInvalidParameterForServerTime(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        // @phpstan-ignore argument.type (Intentionally invalid timestamp to verify runtime validation.)
        LocalTime::fromServerTime('today');
    }

    public function testThatConstructorDoesNotChangeTimestamps(): void
    {
        $this->assertEqualsWithDelta(time(), new LocalTime()->getTimestamp(), 1);
        $this->assertEqualsWithDelta(time(), new LocalTime(time())->getTimestamp(), 1);
    }

    public function testThatServerTimezoneIsIgnored(): void
    {
        $this->assertSame(date('d.m.Y H:i'), LocalTime::fromServerTime(time())->format('d.m.Y H:i'));
        $this->assertSame('01.03.2016 12:34', LocalTime::fromServerTime(new DateTimeImmutable('2016-03-01 12:34')->getTimestamp())->format('d.m.Y H:i'));
        $this->assertSame('01.04.2016 12:34', LocalTime::fromServerTime(new DateTimeImmutable('2016-04-01 12:34')->getTimestamp())->format('d.m.Y H:i'));
    }

    public function testThatCurrentHourKeepsCurrentHourWithDSTchange(): void
    {
        date_default_timezone_set('Europe/Berlin');

        $this->assertSame('01.03.2016 12:34', LocalTime::fromServerTime(new DateTimeImmutable('2016-03-01 12:34')->getTimestamp())->format('d.m.Y H:i'));
        $this->assertSame('01.04.2016 12:34', LocalTime::fromServerTime(new DateTimeImmutable('2016-04-01 12:34')->getTimestamp())->format('d.m.Y H:i'));
    }

    public function testThatObjectHasUTCTimezone(): void
    {
        $this->assertSame('UTC', new LocalTime()->getTimezone()->getName());
        $this->assertSame('UTC', new LocalTime(time())->getTimezone()->getName());
        $this->assertSame('UTC', LocalTime::fromServerTime(time())->getTimezone()->getName());
        $this->assertSame('UTC', LocalTime::fromString('2016-01-01 12:00:00+06:00')->getTimezone()->getName());
    }

    public function testThatGivenTimezoneWillBeIgnored(): void
    {
        $this->assertSame('13:54:17', LocalTime::fromString('13:54:17GMT-07:30')->format('H:i:s'));
        $this->assertSame('13:54:17', LocalTime::fromString('13:54:17+0400')->format('H:i:s'));
    }

    public function testConversionToServerTime(): void
    {
        $Object = LocalTime::fromString('2016-01-31 12:34:56');

        $this->assertSame('12:34:56 +00:00', $Object->format('H:i:s P'));
        $this->assertSame('12:34:56 +03:00', $Object->toServerTime()->format('H:i:s P'));
        $this->assertNotSame($Object->getTimestamp(), $Object->toServerTimestamp());
        $this->assertSame($Object->getTimestamp() - 3 * 3600, $Object->toServerTimestamp());
    }

    public function testMonthStartAndEnd(): void
    {
        $testArray = [[
            'start' => '2014-01-01 00:00:00',
            'end' => '2014-01-31 23:59:59',
            'input' => [
                '2014-01-01',
                '2014-01-01 00:00:00',
                '2014-01-15 12:34:56',
                '2014-01-31 23:45:43',
            ],
        ], [
            'start' => '2016-02-01 00:00:00',
            'end' => '2016-02-29 23:59:59',
            'input' => ['2016-02-28'],
        ], [
            'start' => '2017-03-01 00:00:00',
            'end' => '2017-03-31 23:59:59',
            'input' => ['2017-03-05'],
        ],
        ];

        foreach ($testArray as $setup) {
            foreach ($setup['input'] as $input) {
                $date = LocalTime::fromString($input);
                $this->assertEquals($setup['start'], $date->startOfMonth()->format('Y-m-d H:i:s'), 'Input was "' . $input . '"');
                $this->assertEquals($setup['end'], $date->endOfMonth()->format('Y-m-d H:i:s'), 'Input was "' . $input . '"');
            }
        }
    }

    public function testYearStartAndEnd(): void
    {
        $testArray = [[
            'start' => '2016-01-01 00:00:00',
            'end' => '2016-12-31 23:59:59',
            'input' => ['2016-01-01', '2016-02-29', '2016-06-21', '2016-12-30'],
        ], [
            'start' => '2017-01-01 00:00:00',
            'end' => '2017-12-31 23:59:59',
            'input' => ['2017-03-14', '2017-05-21', '2017-08-01', '2017-11-12'],
        ], [
            'start' => '2001-01-01 00:00:00',
            'end' => '2001-12-31 23:59:59',
            'input' => ['2001-02-03', '2001-04-25', '2001-06-18', '2001-12-31'],
        ],
        ];

        foreach ($testArray as $setup) {
            foreach ($setup['input'] as $input) {
                $date = LocalTime::fromString($input);
                $this->assertEquals($setup['start'], $date->startOfYear()->format('Y-m-d H:i:s'), 'Input was "' . $input . '"');
                $this->assertEquals($setup['end'], $date->endOfYear()->format('Y-m-d H:i:s'), 'Input was "' . $input . '"');
            }
        }
    }

    public function testWeekstartAndWeekendForMonday(): void
    {
        $weekStart = new WeekStart(new FakeTranslator(), WeekStart::MONDAY);

        $today = new DateTimeImmutable('2015-09-17 10:22:20')->getTimestamp();

        $this->assertSame('14.09.2015 00:00:00', LocalTime::fromServerTime($today)->startOfWeek($weekStart)->format('d.m.Y H:i:s'));
        $this->assertSame('20.09.2015 23:59:59', LocalTime::fromServerTime($today)->endOfWeek($weekStart)->format('d.m.Y H:i:s'));
    }

    public function testWeekstartAndWeekendForSunday(): void
    {
        $weekStart = new WeekStart(new FakeTranslator(), WeekStart::SUNDAY);

        $today = new DateTimeImmutable('2015-09-17 10:22:20')->getTimestamp();

        $this->assertSame('13.09.2015 00:00:00', LocalTime::fromServerTime($today)->startOfWeek($weekStart)->format('d.m.Y H:i:s'));
        $this->assertSame('19.09.2015 23:59:59', LocalTime::fromServerTime($today)->endOfWeek($weekStart)->format('d.m.Y H:i:s'));
    }

    public function testWeekstartAndWeekendForSundayThatWasABug(): void
    {
        $weekStart = new WeekStart(new FakeTranslator(), WeekStart::SUNDAY);

        $today = new DateTimeImmutable('2015-10-25 00:00')->getTimestamp();
        $end = new DateTimeImmutable('2015-10-31 23:59:59')->getTimestamp();

        $this->assertSame('25.10.2015 00:00:00', LocalTime::fromServerTime($today)->startOfWeek($weekStart)->format('d.m.Y H:i:s'));
        $this->assertSame('25.10.2015 00:00:00', LocalTime::fromServerTime($end)->startOfWeek($weekStart)->format('d.m.Y H:i:s'));
        $this->assertSame('31.10.2015 23:59:59', LocalTime::fromServerTime($today)->endOfWeek($weekStart)->format('d.m.Y H:i:s'));
        $this->assertSame('31.10.2015 23:59:59', LocalTime::fromServerTime($end)->endOfWeek($weekStart)->format('d.m.Y H:i:s'));
    }

    public function testPeriodBoundariesDoNotChangeTheOriginalObject(): void
    {
        $date = LocalTime::fromString('2016-02-17 12:34:56');

        $date->startOfWeek();
        $date->endOfWeek();
        $date->startOfMonth();
        $date->endOfMonth();
        $date->startOfYear();
        $date->endOfYear();

        $this->assertSame('2016-02-17 12:34:56', $date->format('Y-m-d H:i:s'));
    }

    public function testServerTimeWeekCalculations(): void
    {
        $localTime = LocalTime::fromServerTime(new DateTimeImmutable('2015-09-17 10:22:20')->getTimestamp());

        $this->assertSame('14.09.2015 00:00:00', $localTime->startOfWeek()->format('d.m.Y H:i:s'));
        $this->assertSame('20.09.2015 23:59:59', $localTime->endOfWeek()->format('d.m.Y H:i:s'));
        $this->assertSame(38, $localTime->week());
        $this->assertSame(new DateTimeImmutable('2015-09-14 00:00')->getTimestamp(), Time::weekstart($localTime->toServerTimestamp()));
        $this->assertSame(new DateTimeImmutable('2015-09-20 23:59:59')->getTimestamp(), Time::weekend($localTime->toServerTimestamp()));
    }

    public function testWeekNumberUsesExplicitWeekStartAtTheYearBoundary(): void
    {
        $translator = new FakeTranslator();
        $date = LocalTime::fromString('2016-01-03 12:00:00');
        $monday = new WeekStart($translator, WeekStart::MONDAY);
        $sunday = new WeekStart($translator, WeekStart::SUNDAY);

        $this->assertSame(53, $date->week());
        $this->assertSame(53, $date->week($monday));
        $this->assertSame(1, $date->week($sunday));
        $this->assertSame('2015-12-28', $date->startOfWeek($monday)->format('Y-m-d'));
        $this->assertSame('2016-01-03', $date->startOfWeek($sunday)->format('Y-m-d'));
    }

    public function testWeekNumberDoesNotNormalizeASkippedLocalDate(): void
    {
        date_default_timezone_set('Pacific/Kiritimati');

        $date = new LocalTime(new DateTimeImmutable('1994-12-31 12:00:00 UTC')->getTimestamp());
        $monday = new WeekStart(new FakeTranslator(), WeekStart::MONDAY);
        $sunday = new WeekStart(new FakeTranslator(), WeekStart::SUNDAY);

        $this->assertSame(52, $date->week());
        $this->assertSame(52, $date->week($monday));
        $this->assertSame(52, $date->week($sunday));
        $this->assertSame('1994-12-31', $date->format('Y-m-d'));

        $date->modify('+1 day');

        $this->assertSame(52, $date->week());
        $this->assertSame(52, $date->week($monday));
        $this->assertSame(1, $date->week($sunday));
    }

    #[DataProvider('instants')]
    public function testInstantUsesTheKnownOffsetOrTheTimezone(string $localTime, ?int $offset, string $timezone, string $expected): void
    {
        $instant = LocalTime::fromString($localTime)->toInstant($offset, new DateTimeZone($timezone));

        $this->assertSame($expected, $instant->format('c'));
    }

    /**
     * @return iterable<string, array{string, int|null, string, string}>
     */
    public static function instants(): iterable
    {
        yield 'known offset' => ['2026-07-01 18:00:00', 60, 'Europe/Berlin', '2026-07-01T18:00:00+01:00'];
        yield 'known offset of zero' => ['2026-07-01 18:00:00', 0, 'Europe/Berlin', '2026-07-01T18:00:00+00:00'];
        yield 'negative offset below one hour' => ['2026-07-01 18:00:00', -30, 'Europe/Berlin', '2026-07-01T18:00:00-00:30'];
        yield 'summer time' => ['2026-07-01 18:00:00', null, 'Europe/Berlin', '2026-07-01T18:00:00+02:00'];
        yield 'winter time' => ['2026-01-15 18:00:00', null, 'America/New_York', '2026-01-15T18:00:00-05:00'];
        yield 'shortly before summer time' => ['2026-03-29 01:30:00', null, 'Europe/Berlin', '2026-03-29T01:30:00+01:00'];
    }

    public function testToday(): void
    {
        $this->assertTrue(LocalTime::fromServerTime(time())->isToday());
    }
}
