<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity;

use App\Component\Activity\PaceFormatter;
use App\Component\Activity\Value\SignedDifference;
use App\Component\Unit\PaceUnit;
use App\Entity\Sport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaceFormatterTest extends TestCase
{
    #[DataProvider('sportUnits')]
    public function testFormatsEveryPersistedSportUnit(int $unitId, string $expected): void
    {
        $sport = new Sport()->setSpeed($unitId);

        $this->assertSame($expected, PaceFormatter::forSport($sport)->format(300));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function sportUnits(): iterable
    {
        yield 'seconds per kilometer' => [0, "5:00\u{A0}min/km"];
        yield 'seconds per mile' => [1, "8:03\u{A0}min/mi"];
        yield 'seconds per 500 m' => [2, "2:30\u{A0}min/500m"];
        yield 'seconds per 500 yd' => [3, "2:17\u{A0}min/500y"];
        yield 'seconds per 100 m' => [4, "0:30\u{A0}min/100m"];
        yield 'seconds per 100 yd' => [5, "0:27\u{A0}min/100y"];
        yield 'kilometers per hour' => [6, "12,0\u{A0}km/h"];
        yield 'miles per hour' => [7, "7,5\u{A0}mph"];
        yield 'meters per second' => [8, "3,3\u{A0}m/s"];
    }

    public function testFormatsUsingSportUnitOrFallback(): void
    {
        $sport = new Sport()->setSpeed(PaceUnit::MilesPerHour->value);
        $this->assertSame("7,5\u{A0}mph", PaceFormatter::forSport($sport)->format(300));

        $sport->setSpeed(999);
        $this->assertSame("12,0\u{A0}km/h", PaceFormatter::forSport($sport)->format(300));
        $this->assertSame("12,0\u{A0}km/h", PaceFormatter::forSport(null)->format(300));
    }

    public function testFormatsRunningPaceAndMissingDistance(): void
    {
        $formatter = new PaceFormatter(PaceUnit::SecondsPerKilometer);

        $this->assertSame("4:51\u{A0}min/km", $formatter->format(PaceFormatter::secondsPerKilometer(291.5, 1.003)));
        $this->assertSame("-:--\u{A0}min/km", $formatter->format(PaceFormatter::secondsPerKilometer(50.0, 0.0)));
        $this->assertSame("1:01:00\u{A0}min/km", $formatter->format(3660));
    }

    public function testFormatsSwimmingIntervalAndItsComparison(): void
    {
        $formatter = new PaceFormatter(PaceUnit::SecondsPer100m);

        $this->assertSame("1:00\u{A0}min/100m", $formatter->format(PaceFormatter::secondsPerKilometer(30.0, 0.05)));
        $this->assertEquals(new SignedDifference(true, "+0:01\u{A0}min/100m"), $formatter->compare(590, 600));
        $this->assertEquals(new SignedDifference(false, "-0:01\u{A0}min/100m"), $formatter->compare(610, 600));
        $this->assertEquals(new SignedDifference(true, "+0:00\u{A0}min/100m"), $formatter->compare(600, 600));
        $this->assertEquals(new SignedDifference(true, '+0:01'), $formatter->compare(590, 600, false));
        $this->assertNull($formatter->compare(0, 600));
    }
}
