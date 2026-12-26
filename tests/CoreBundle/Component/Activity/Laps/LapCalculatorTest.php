<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Laps;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Lap;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\LapCalculator;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Laps;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class LapCalculatorTest extends TestCase
{
    private LapCalculator $object;

    private Laps $Laps;

    protected function setUp(): void
    {
        $translator = new FakeTranslator();
        $this->Laps = new Laps($translator, new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)));
        $this->object = new LapCalculator($this->Laps, $translator);
    }

    private function trackdata(): TrackSeries
    {
        return new TrackSeries([
            TrackSeries::TIME => [
                0, 60, 120, 180, 240, 300,
                335, 370,
                390, 410, 430,
                464, 498,
                520, 540, 560,
                620, 680, 740, 800, 840,
            ],
            TrackSeries::DISTANCE => [
                0.0, 0.2, 0.4, 0.6, 0.8, 1.0,
                1.2, 1.4,
                1.47, 1.54, 1.60,
                1.8, 2.0,
                2.07, 2.14, 2.20,
                2.4, 2.6, 2.8, 3.0, 3.2,
            ],
            TrackSeries::HEARTRATE => [
                100, 120, 125, 130, 133, 135,
                150, 175,
                170, 165, 160,
                180, 190,
                185, 180, 175,
                170, 160, 150, 140, 130,
            ],
        ]);
    }

    private function route(): RouteSeries
    {
        return new RouteSeries([
            RouteSeries::ELEVATIONS_ORIGINAL => [
                100, 100, 110, 120, 115, 115,
                115, 115,
                115, 115, 115,
                115, 115,
                115, 115, 115,
                115, 115, 120, 110, 100,
            ],
        ]);
    }

    /**
     * @param array<int, int[]>|array<int, float[]> $ExpectedLaps
     */
    private function checkAgainst(array $ExpectedLaps): void
    {
        foreach ($ExpectedLaps as $i => $Lap) {
            $this->assertEquals($Lap[0], $this->Laps->at($i)->duration()->seconds());
            $this->assertEqualsWithDelta($Lap[1], $this->Laps->at($i)->distance()->kilometer(), 0.0001);
            $this->assertEquals($Lap[2], $this->Laps->at($i)->trackDuration()->seconds());
            $this->assertEquals($Lap[3], $this->Laps->at($i)->trackDistance()->kilometer());
            $this->assertEqualsWithDelta($Lap[4], $this->Laps->at($i)->HRavg()->inBPM(), 0.5);
            $this->assertEquals($Lap[5], $this->Laps->at($i)->HRmax()->inBPM());
            $this->assertEquals($Lap[6], $this->Laps->at($i)->elevationUp());
            $this->assertEquals($Lap[7], $this->Laps->at($i)->elevationDown());
        }
    }

    public function testUnsortedDistancesAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Calculator needs sorted array of distances');

        $this->object->setDistances([2.0, 1.0]);
    }

    public function testUnsortedTimesAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Calculator needs sorted array of times');

        $this->object->setTimes([300, 100]);
    }

    public function testSimpleExample(): void
    {
        $this->object->setDistances(LapCalculator::getDistancesFromString(
            '+1.0, 0.4, 0.2, 0.4, 0.2'
        ));
        $this->object->calculateFrom($this->trackdata(), $this->route());

        $this->assertSame(6, $this->Laps->num());
        $this->checkAgainst([
            [300, 1.0, 300, 1.0, 129, 135, 20, 5],
            [70, 0.4, 370, 1.4, 163, 175, 0, 0],
            [60, 0.2, 430, 1.6, 165, 170, 0, 0],
            [68, 0.4, 498, 2.0, 185, 190, 0, 0],
            [62, 0.2, 560, 2.2, 180, 185, 0, 0],
            [280, 1.0, 840, 3.2, 151, 170, 5, 20],
        ]);
    }

    public function testExplicitViewSettingsControlLapElevationAndVO2maxCorrection(): void
    {
        $translator = new FakeTranslator();
        $flat = new RunalyzeConfigurationList($translator, [
            'activity-view.ELEVATION_TRESHOLD' => '50',
            'data.HF_MAX' => '200',
            'vo2max.VO2MAX_USE_CORRECTION_FOR_ELEVATION' => 'false',
        ]);
        $hill = new RunalyzeConfigurationList($translator, [
            'activity-view.ELEVATION_TRESHOLD' => '3',
            'data.HF_MAX' => '200',
            'vo2max.VO2MAX_USE_CORRECTION_FOR_ELEVATION' => 'true',
            'vo2max.VO2MAX_CORRECTION_POSITIVE_ELEVATION' => '5',
            'vo2max.VO2MAX_CORRECTION_NEGATIVE_ELEVATION' => '-1',
        ]);
        $flatLaps = new Laps($translator, new AccountActivityViewSettings($flat));
        $hillLaps = new Laps($translator, new AccountActivityViewSettings($hill));

        foreach ([$flatLaps, $hillLaps] as $laps) {
            $laps->enableCalculationOfAdditionalValues();
            $laps->calculateFrom([1.0], $this->trackdata(), $this->route());
        }

        $flatLap = $flatLaps->at(0);
        $hillLap = $hillLaps->at(0);
        $this->assertSame(15, $flatLap->elevationUp());
        $this->assertSame(0, $flatLap->elevationDown());
        $this->assertSame(20, $hillLap->elevationUp());
        $this->assertSame(5, $hillLap->elevationDown());
        $this->assertGreaterThan(
            (float) $flatLap->additionalValues()[ActivityDetails::VO2MAX],
            (float) $hillLap->additionalValues()[ActivityDetails::VO2MAX]
        );
    }

    public function testWithoutRoute(): void
    {
        $this->object->setDistances(LapCalculator::getDistancesFromString(
            '+1.0, 0.4, 0.2, 0.4, 0.2'
        ));
        $this->object->calculateFrom($this->trackdata());

        $this->assertSame(6, $this->Laps->num());
        $this->checkAgainst([
            [300, 1.0, 300, 1.0, 129, 135, 0, 0],
            [70, 0.4, 370, 1.4, 163, 175, 0, 0],
            [60, 0.2, 430, 1.6, 165, 170, 0, 0],
            [68, 0.4, 498, 2.0, 185, 190, 0, 0],
            [62, 0.2, 560, 2.2, 180, 185, 0, 0],
            [280, 1.0, 840, 3.2, 151, 170, 0, 0],
        ]);
    }

    public function testConsecutiveDistances(): void
    {
        $this->object->setDistances([
            1.0, 2.0, 3.0,
        ]);
        $this->object->calculateFrom($this->trackdata());

        $this->assertSame(4, $this->Laps->num());
        $this->assertEqualsWithDelta(1.0, $this->Laps->at(0)->distance()->kilometer(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.0, $this->Laps->at(1)->distance()->kilometer(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.0, $this->Laps->at(2)->distance()->kilometer(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.0, $this->Laps->at(0)->trackDistance()->kilometer(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(2.0, $this->Laps->at(1)->trackDistance()->kilometer(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(3.0, $this->Laps->at(2)->trackDistance()->kilometer(), PHP_FLOAT_EPSILON);
    }

    public function testConsecutiveTimes(): void
    {
        $this->object->setTimes([
            300, 370, 430, 498, 560, 840,
        ]);
        $this->object->calculateFrom($this->trackdata());

        $this->assertSame(6, $this->Laps->num());
        $this->assertEquals(300, $this->Laps->at(0)->duration()->seconds());
        $this->assertEquals(70, $this->Laps->at(1)->duration()->seconds());
        $this->assertEquals(60, $this->Laps->at(2)->duration()->seconds());
        $this->assertEquals(68, $this->Laps->at(3)->duration()->seconds());
        $this->assertEquals(62, $this->Laps->at(4)->duration()->seconds());
        $this->assertEquals(280, $this->Laps->at(5)->duration()->seconds());
    }

    /**
     * @param list<float> $expected
     */
    #[DataProvider('distanceStrings')]
    public function testDistancesFromString(string $string, array $expected): void
    {
        $this->assertSame($expected, LapCalculator::getDistancesFromString($string));
    }

    /**
     * @return iterable<string, array{string, list<float>}>
     */
    public static function distanceStrings(): iterable
    {
        yield 'absolute distances' => ['1,2.5,3', [1.0, 2.5, 3.0]];
        yield 'lengths of the laps' => ['+1, 2.5, 3', [1.0, 3.5, 6.5]];
        yield 'not ascending' => ['1,3,2.5', []];
        yield 'negative length' => ['+1,-2', []];
        yield 'empty string' => ['', [0.0]];
        yield 'no number' => ['+abc', [0.0]];
        yield 'missing length' => ['+1,,2', [1.0, 1.0, 3.0]];
    }

    public function testDistanceOfZeroDoesNotCreateALap(): void
    {
        $this->object->setDistances([0.0, 1.0, 1.0, 3.2]);
        $this->object->calculateFrom($this->trackdata());

        $this->assertSame([300.0, 540.0], array_map(
            static fn (Lap $lap): float => $lap->duration()->seconds(),
            $this->Laps->objects()
        ));
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1308
     */
    public function testSpareData(): void
    {
        $this->object->setDistances([
            1, 2, 3, 4, 5, 6, 7, 8, 9, 10,
        ]);
        $this->object->calculateFrom(
            new TrackSeries([
                TrackSeries::TIME => [
                    0, 150, 300,
                    450, 600,
                    800,
                    1200,
                    2200,
                    2750,
                ],
                TrackSeries::DISTANCE => [
                    0.0, 0.5, 1.0,
                    1.6, 2.1,
                    2.8,
                    4.1,
                    7.3,
                    8.9,
                ],
                TrackSeries::HEARTRATE => [
                    150, 150, 150,
                    150, 150,
                    150,
                    150,
                    150,
                    150,
                ],
            ])
        );

        $this->assertSame(10, $this->Laps->num());
        $this->checkAgainst([
            [300, 1.0,  300, 1.0, 150, 150, 0, 0],
            [300, 1.1,  600, 2.1, 150, 150, 0, 0],
            [600, 2.0, 1200, 4.1, 150, 150, 0, 0],
            [0, 0.0, 1200, 4.1,   0,   0, 0, 0],
            [1000, 3.2, 2200, 7.3, 150, 150, 0, 0],
            [0, 0.0, 2200, 7.3,   0,   0, 0, 0],
            [0, 0.0, 2200, 7.3,   0,   0, 0, 0],
            [550, 1.6, 2750, 8.9, 150, 150, 0, 0],
            [0, 0.0, 2750, 8.9,   0,   0, 0, 0],
            [0, 0.0, 2750, 8.9,   0,   0, 0, 0],
        ]);
    }

    public function testTimesFromString(): void
    {
        $this->assertEquals(
            [15 * 60, 45 * 60 + 30, 3600 + 60 + 1],
            LapCalculator::getTimesFromString('15:00, 45:30, 1:01:01')
        );
    }

    public function testTimesFromStringWithShortNotationForMinutes(): void
    {
        $this->assertEquals(
            [5 * 60, 15 * 60, 20 * 60],
            LapCalculator::getTimesFromString("+5', 10', 5'")
        );
    }
}
