<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Parser;

use App\Services\Import\Parser\Tcx;
use App\Services\Import\Parser\TcxActivity;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class TcxTest extends AbstractActivityParserTestCase
{
    protected Tcx $Parser;

    protected function setUp(): void
    {
        $this->Parser = new Tcx();
    }

    public function testStandardFile(): void
    {
        $this->parseFile($this->Parser, 'tcx/Standard.tcx');

        $this->assertSame('2011-07-10 11:47', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(6523, $this->Container->ActivityData->Duration, 30);
        $this->assertEqualsWithDelta(7200 - 8 * 60 - 21, $this->Container->ActivityData->ElapsedTime, 5);

        $this->assertEqualsWithDelta(22.224, $this->Container->ActivityData->Distance, 0.1);
        $this->assertEqualsWithDelta(1646, $this->Container->ActivityData->EnergyConsumption, 10);
        $this->assertEqualsWithDelta(145, $this->Container->ActivityData->AvgHeartRate, 2);
        $this->assertEqualsWithDelta(172, $this->Container->ActivityData->MaxHeartRate, 2);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);

        $this->checkExpectedPauseData([
            [19, 57, 112, 73],
            [19, 1, 73, 71],
            [3676, 92, 143, 110],
            [3720, 11, 125, 126],
            [6176, 20, 140, 133],
        ]);
    }

    public function testSwimTraining(): void
    {
        $this->parseFile($this->Parser, 'tcx/Swim-without-time_by-Timekiller.tcx');

        $this->assertSame('2012-04-13 13:51', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(2100, $this->Container->ActivityData->Duration, 30);
        $this->assertEqualsWithDelta(2100, $this->Container->ActivityData->ElapsedTime, 30);

        $this->assertSame('Other', $this->Container->Metadata->getSportName());
        $this->assertSame('Forerunner 310XT-000', $this->Container->Metadata->getCreatorDetails());
    }

    public function testIndoorActivity(): void
    {
        $this->parseFile($this->Parser, 'tcx/Indoor-Training.tcx');

        $this->assertSame('2012-02-10 16:48', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(7204, $this->Container->ActivityData->Duration, 70);
        $this->assertEquals(7204, $this->Container->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(122, $this->Container->ActivityData->AvgHeartRate, 2);
        $this->assertEqualsWithDelta(149, $this->Container->ActivityData->MaxHeartRate, 2);
    }

    public function testMultiSport(): void
    {
        $this->parseFile($this->Parser, 'tcx/Multisport.tcx');

        $this->assertCount(3, $this->Containers);

        $this->assertSame('2013-04-18 18:14', gmdate('Y-m-d H:i', $this->Containers[0]->Metadata->getTimestamp()));
        $this->assertEquals(120, $this->Containers[0]->Metadata->getTimezoneOffset());
        $this->assertEqualsWithDelta(494, $this->Containers[0]->ActivityData->Duration, 20);
        $this->assertEqualsWithDelta(2.355, $this->Containers[0]->ActivityData->Distance, 0.1);

        $this->assertSame('2013-04-18 18:24', gmdate('Y-m-d H:i', $this->Containers[1]->Metadata->getTimestamp()));
        $this->assertEquals(120, $this->Containers[1]->Metadata->getTimezoneOffset());
        $this->assertEqualsWithDelta(3571, $this->Containers[1]->ActivityData->Duration, 30);
        $this->assertEqualsWithDelta(11.46, $this->Containers[1]->ActivityData->Distance, 0.1);

        $this->assertSame('2013-04-18 19:35', gmdate('Y-m-d H:i', $this->Containers[2]->Metadata->getTimestamp()));
        $this->assertEquals(120, $this->Containers[2]->Metadata->getTimezoneOffset());
        $this->assertEqualsWithDelta(420, $this->Containers[2]->ActivityData->Duration, 10);
        $this->assertEqualsWithDelta(2.355, $this->Containers[2]->ActivityData->Distance, 0.1);
    }

    public function testFileFromDakota(): void
    {
        $this->parseFile($this->Parser, 'tcx/Dakota.tcx');

        $this->assertSame('2012-08-19 09:21', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(2.34, $this->Container->ActivityData->Distance, 0.1);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertEmpty($this->Container->ContinuousData->Power);
    }

    public function testWattExtensionWithoutNamespace(): void
    {
        $this->parseFile($this->Parser, 'tcx/watt-extension-without-namespace.tcx');

        $this->assertSame('2013-11-03 14:05', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(
            [0, 10, 20, 30, 41, 41, 41, 117, 155, 182, 188, 186, 182, 178, 181, 180, 179, 178, 179, 180, 181, 180, 180, 178],
            $this->Container->ContinuousData->Power
        );
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/2012
     */
    public function testPowerInNS2Extension(): void
    {
        $this->parseFile($this->Parser, 'tcx/Power-ns2-extension.tcx');

        $this->assertNotEmpty($this->Container->ContinuousData->Power);
        $this->assertNotNull($this->Container->ActivityData->AvgPower);
        $this->assertEquals(210, round($this->Container->ActivityData->AvgPower));
    }

    public function testMissingDistancePoints(): void
    {
        $this->parseFile($this->Parser, 'tcx/missing-distances.tcx');

        $this->assertSame('2010-12-27 15:46', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        foreach ($this->Container->ContinuousData->Distance as $i => $km) {
            if ($i > 0) {
                $this->assertGreaterThanOrEqual($this->Container->ContinuousData->Distance[$i - 1], $km, 'Distance is decreasing');
            }
        }
    }

    public function testFileFromRuntastic(): void
    {
        $this->parseFile($this->Parser, 'tcx/Runtastic.tcx');

        $this->assertSame('2015-05-10 16:13', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(61, $this->Container->ActivityData->Duration, 5);
        $this->assertEqualsWithDelta(0.113, $this->Container->ActivityData->Distance, 0.01);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);

        $this->assertEquals(
            [23, 25, 27, 31, 32, 35, 37, 39, 45, 50],
            array_slice($this->Container->ContinuousData->Time, 10, 10)
        );
        $this->assertEquals(
            [0.0, 0.0, 0.0, 0.052, 0.052, 0.052, 0.052, 0.052, 0.071, 0.085],
            array_slice($this->Container->ContinuousData->Distance, 10, 10)
        );
    }

    public function testRouteOnly(): void
    {
        $this->parseFile($this->Parser, 'tcx/Route-only.tcx');

        $this->assertSame('route-only', $this->Container->Metadata->getDescription());
        $this->assertEqualsWithDelta(0.4, $this->Container->ActivityData->Distance, 0.05);

        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1679#issuecomment-169980611
     */
    public function testDoubledCadence(): void
    {
        $this->parseFile($this->Parser, 'tcx/Treadmill-doubled-cadence.tcx');

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);

        $this->assertEqualsWithDelta(67, $this->Container->ActivityData->AvgCadence, 0.5);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1445
     */
    public function testFirstPointEmpty(): void
    {
        $this->parseFile($this->Parser, 'tcx/First-point-empty.tcx');

        $this->assertEqualsWithDelta(142.0, $this->Container->ActivityData->Duration, PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.601, $this->Container->ActivityData->Distance, 0.001);

        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
    }

    /**
     * Regression test for TcxActivity::parseLaps() with exactly one <Lap> element.
     *
     * SimpleXMLElement::key() always returns a string. For exactly one <Lap>
     * child, that string is the tag name ("Lap") instead of an integer index.
     * parseLaps() used to detect the first lap via a loose "$i == 0"
     * comparison. Under PHP 7.4, "Lap" == 0 evaluated to true (non-numeric
     * strings were silently cast to 0 for comparisons), so the check passed
     * by accident. Since PHP 8.0's "saner string to number comparisons"
     * (https://wiki.php.net/rfc/string_to_number_comparison), "Lap" == 0
     * evaluates to false, so the correction of Metadata->Timestamp based on
     * the earlier (and correct) <Lap StartTime> / first-trackpoint value was
     * silently skipped for single-lap activities. The later (and incorrect)
     * <Activity><Id> timestamp remained in place instead, which in turn
     * shifted every derived value (e.g. ActivityData->Duration).
     *
     * This is checked directly on Metadata->getTimestamp(), independent of
     * ActivityData->Duration, ContinuousData or any filter, since Duration
     * is only derived from the timestamp several processing stages later
     * (see AbstractActivityParserTestCase::setContainerFrom()). Asserting
     * on the root cause directly makes a future regression immediately
     * diagnosable instead of only showing up as an unexplained Duration
     * mismatch.
     *
     * @see https://wiki.php.net/rfc/string_to_number_comparison
     */
    public function testSingleLapUsesEarlierLapStartTimeNotLaterActivityId(): void
    {
        $this->parseFile($this->Parser, 'tcx/First-point-empty.tcx');

        // <Id> is 2015-07-09T08:38:46Z (later).
        // The single <Lap StartTime="2015-07-09T08:38:33Z"> is 13s earlier and must win,
        // exactly as it already does for multi-lap files.
        // Last trackpoint is 08:40:55Z, i.e. 142s after the (correct) StartTime baseline.
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());
        $this->assertSame(
            '2015-07-09 10:38:33',
            gmdate('Y-m-d H:i:s', $this->Container->Metadata->getTimestamp())
        );
        $this->assertEqualsWithDelta(142.0, $this->Container->ActivityData->Duration, PHP_FLOAT_EPSILON);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1782
     * @see https://github.com/Runalyze/Runalyze/issues/1779
     */
    #[\PHPUnit\Framework\Attributes\Group('dependsOnTimezoneDatabase')]
    public function testWrongTimeZoneByPolarThatShouldBeFixedWithTimeZoneLookup(): void
    {
        $this->parseFile($this->Parser, 'tcx/Wrong-time-zone-by-polar.tcx');

        $this->assertTrue($this->applyTimezoneLookup($this->Container, $this->createTimezoneLookup()), 'Timezone lookup could not be applied.');

        $this->assertSame('2016-04-10 19:40', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(1765, $this->Container->ActivityData->Duration, 10);
        $this->assertEqualsWithDelta(3.64, $this->Container->ActivityData->Distance, 0.01);

        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1948
     */
    public function testNegativePauseFromSigma(): void
    {
        $this->parseFile($this->Parser, 'tcx/negative-pause.tcx');

        $this->assertGreaterThan(0, count($this->Container->Pauses));
        foreach ($this->Container->Pauses as $pause) {
            $this->assertGreaterThan(0, $pause->getDuration());
        }
    }

    /**
     * @see Supportticket #001865
     */
    public function testIndoorActivityWithDistanceForSingleLap(): void
    {
        $this->parseFile($this->Parser, 'tcx/Polar-one-lap-indoor-with-distance.tcx');

        $this->assertEquals(13, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(0.094, $this->Container->ActivityData->Distance, 0.001);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);

        $this->assertEmpty($this->Container->ContinuousData->Latitude);
        $this->assertEmpty($this->Container->ContinuousData->Longitude);
        $this->assertEmpty($this->Container->ContinuousData->Distance);
        $this->assertEmpty($this->Container->ContinuousData->Altitude);

        $this->assertNull($this->Container->ActivityData->AvgPower);
    }

    #[DataProvider('daylightSavingChangeProvider')]
    public function testDaylightSavingChangeDoesNotAffectTimes(string $firstPoint, string $expectedLocalStart, int $expectedOffset): void
    {
        $this->parseFileContent($this->Parser, $this->activityWithPointEveryMinute($firstPoint, $firstPoint));

        $this->assertSame($expectedLocalStart, gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame($expectedOffset, $this->Container->Metadata->getTimezoneOffset());
        $this->assertSame([60, 120, 180, 240], $this->Container->ContinuousData->Time);
        $this->assertCount(0, $this->Container->Pauses);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function daylightSavingChangeProvider(): iterable
    {
        yield 'start of daylight saving time' => ['2026-03-29T00:58:00Z', '2026-03-29 01:58', 60];
        yield 'end of daylight saving time' => ['2026-10-25T00:58:00Z', '2026-10-25 02:58', 120];
    }

    public function testStartWithOffsetAndTrackpointsInUtcAreCombined(): void
    {
        $this->parseFileContent($this->Parser, $this->activityWithPointEveryMinute('2026-06-01T10:00:00+05:30', '2026-06-01T04:30:00Z'));

        $this->assertSame('2026-06-01 10:00', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(330, $this->Container->Metadata->getTimezoneOffset());
        $this->assertSame([60, 120, 180, 240], $this->Container->ContinuousData->Time);
    }

    public function testMissingAltitudeIsNotImportedAsSeaLevel(): void
    {
        $this->parseFileContent($this->Parser, $this->activityWithPointEveryMinute('2026-06-01T10:00:00Z', '2026-06-01T10:00:00Z', [150, null, 160, 0, 5]), false);

        $this->assertSame([null, 160, 0, 5], $this->Container->ContinuousData->Altitude);
    }

    public function testDecimalsOfAltitudeAreKept(): void
    {
        $this->parseFileContent($this->Parser, $this->activityWithPointEveryMinute('2026-06-01T10:00:00Z', '2026-06-01T10:00:00Z', [150, 150.8, 151.2]), false);

        $this->assertSame([150.8, 151.2], $this->Container->ContinuousData->Altitude);
    }

    /**
     * @param list<float|int|null> $altitudes
     */
    private function activityWithPointEveryMinute(string $start, string $firstPoint, array $altitudes = [150, 150, 150, 150, 150]): string
    {
        $time = new DateTimeImmutable($firstPoint);
        $points = '';

        foreach ($altitudes as $i => $altitude) {
            $points .= sprintf(
                '<Trackpoint><Time>%s</Time>%s<DistanceMeters>%d</DistanceMeters></Trackpoint>',
                $time->modify(sprintf('+%d minutes', $i))->format('Y-m-d\TH:i:s\Z'),
                $altitude === null ? '' : sprintf('<AltitudeMeters>%s</AltitudeMeters>', $altitude),
                200 * $i
            );
        }

        return sprintf(
            '<?xml version="1.0"?><TrainingCenterDatabase><Activities><Activity Sport="Running"><Id>%1$s</Id><Lap StartTime="%1$s"><TotalTimeSeconds>240</TotalTimeSeconds><DistanceMeters>800</DistanceMeters><Intensity>Active</Intensity><Track>%2$s</Track></Lap></Activity></Activities></TrainingCenterDatabase>',
            $start,
            $points
        );
    }
}
