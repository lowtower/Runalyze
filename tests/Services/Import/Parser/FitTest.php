<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Parser;

use App\Component\Activity\Value\SelfEvaluationFeeling;
use App\Component\Sport\InternalSport;
use App\Services\Import\Converter\FitConverter;
use App\Services\Import\Data\ActivityDataContainer;
use App\Services\Import\Exception\ParserException;
use App\Services\Import\Exception\UnsupportedFileException;
use App\Services\Import\Parser\Fit;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class FitTest extends AbstractActivityParserTestCase
{
    protected Fit $Parser;

    protected FitConverter $Converter;

    protected function setUp(): void
    {
        $this->Parser = new Fit();
        $this->Converter = new FitConverter($_SERVER['FIT_DECODER_PATH']);
    }

    /**
     * @param string $file file path relative to 'testfiles/'
     */
    protected function convertAndParse(string $file, bool $completeAfterwards = true, bool $runFilter = true): void
    {
        $outputFile = $this->Converter->convertFile($this->pathToTestFiles() . $file);
        $this->FilesToClear[] = $outputFile;

        $this->Parser->setFileName($outputFile);
        $this->Parser->parse();

        $this->setContainerFrom($this->Parser, $completeAfterwards, $runFilter);
    }

    protected function checkThatTimeIsStrictIncreasing(?ActivityDataContainer $container = null): void
    {
        $container = $container ?: $this->Container;

        $num = count($container->ContinuousData->Time);

        for ($i = 2; $i < $num; ++$i) {
            $this->assertGreaterThan(
                $container->ContinuousData->Time[$i - 1],
                $container->ContinuousData->Time[$i],
                sprintf('Time array is not continuously increasing at index %u', $i)
            );
        }
    }

    public function testStandardFile(): void
    {
        $this->convertAndParse('fit/Standard.fit');

        $this->assertSame('2014-03-29 12:17', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertEqualsWithDelta(8.983, $this->Container->ActivityData->Distance, 0.001);
        $this->assertEqualsWithDelta(124, $this->Container->ActivityData->AvgHeartRate, 0.5);
        $this->assertSame(146, $this->Container->ActivityData->MaxHeartRate);
        $this->assertSame(305, $this->Container->ActivityData->EnergyConsumption);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertEmpty($this->Container->ContinuousData->GroundContactTime);
        $this->assertEmpty($this->Container->ContinuousData->VerticalOscillation);

        $this->assertFalse($this->Container->Rounds->isEmpty());
    }

    public function testFenix2File(): void
    {
        $this->convertAndParse('fit/Fenix-2.fit');

        $this->assertEquals(975, $this->Container->ActivityData->Duration);
        $this->assertEquals(1210, $this->Container->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(2.94, $this->Container->ActivityData->Distance, 0.01);
        $this->assertEqualsWithDelta(137, $this->Container->ActivityData->AvgHeartRate, 0.5);
        $this->assertSame(169, $this->Container->ActivityData->MaxHeartRate);
        $this->assertSame(159, $this->Container->ActivityData->EnergyConsumption);
        $this->assertEqualsWithDelta(216, $this->Container->ActivityData->AvgGroundContactTime, 0.5);
        $this->assertEqualsWithDelta(92, $this->Container->ActivityData->AvgVerticalOscillation, 0.5);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Temperature);
        $this->assertNotEmpty($this->Container->ContinuousData->GroundContactTime);
        $this->assertNotEmpty($this->Container->ContinuousData->VerticalOscillation);

        $this->assertFalse($this->Container->Rounds->isEmpty());

        $this->assertEquals(53, $this->Container->FitDetails->VO2maxEstimate);
        $this->assertSame(816, $this->Container->FitDetails->RecoveryTime);
    }

    public function testFenix2FileWithPauses(): void
    {
        $this->convertAndParse('fit/Fenix-2-pauses.fit');

        $this->assertEquals(2810, $this->Container->ActivityData->Duration);
        $this->assertEquals(3046, $this->Container->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(10.547, $this->Container->ActivityData->Distance, 0.001);

        $this->assertEqualsWithDelta(2810, end($this->Container->ContinuousData->Time), 2);

        $this->assertEquals(65, $this->Container->FitDetails->VO2maxEstimate);
        $this->assertSame(932, $this->Container->FitDetails->RecoveryTime);

        $this->checkExpectedPauseData([
            [267, 14, 144, 130],
            [451, 53, 151, 104],
            [1424, 73, 145, 106],
            [2435, 35, 139, 111],
            [2629, 51, 136, 100],
            [2744, 9, 150, 144],
        ], 1);
    }

    public function testFenix2FileWithNegativeTime(): void
    {
        $this->convertAndParse('fit/Fenix-2-negative-times.fit');

        $this->assertSame('2014-08-28 09:32', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertEquals(2 * 3600 + 35 * 60 + 21, $this->Container->ActivityData->Duration);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertGreaterThanOrEqual(0, min($this->Container->ContinuousData->Time));
    }

    public function testOtherStartEventsInFR920(): void
    {
        $this->convertAndParse('fit/FR920-additional-start-events.fit');

        $this->assertCount(1, $this->Containers);

        $this->assertEquals(2 * 3600 + 47 * 60 + 22, $this->Container->ActivityData->Duration);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertGreaterThanOrEqual(0, min($this->Container->ContinuousData->Time));
        $this->assertEquals(2 * 3600 + 47 * 60 + 22, end($this->Container->ContinuousData->Time));
    }

    public function testMultisessionFile(): void
    {
        $this->convertAndParse('fit/Multisession.fit');

        $this->assertCount(2, $this->Containers);

        $this->assertSame('2015-05-23 12:52', gmdate('Y-m-d H:i', $this->Containers[0]->Metadata->getTimestamp()));
        $this->assertEquals(1131, $this->Containers[0]->ActivityData->Duration);
        $this->assertEquals(1173, $this->Containers[0]->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(4.111, $this->Containers[0]->ActivityData->Distance, 0.001);

        $this->assertSame('2015-05-23 14:31', gmdate('Y-m-d H:i', $this->Containers[1]->Metadata->getTimestamp()));
        $this->assertEquals(1001, $this->Containers[1]->ActivityData->Duration);
        $this->assertEquals(1118, $this->Containers[1]->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(3.746, $this->Containers[1]->ActivityData->Distance, 0.001);
        $this->assertEqualsWithDelta(1001, end($this->Containers[1]->ContinuousData->Time), 2);
    }

    public function testSimplePauseExample(): void
    {
        $this->convertAndParse('fit/HRV-example.fit');

        $this->assertEquals(60, $this->Container->ActivityData->Duration);
        $this->assertEquals(129, $this->Container->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(70, $this->Container->ActivityData->AvgHeartRate, 0.5);
        $this->assertSame(100, $this->Container->ActivityData->MaxHeartRate);

        $this->assertEqualsWithDelta(60, end($this->Container->ContinuousData->Time), 2);

        $this->checkExpectedPauseData([
            [41, 69, 100, 69],
        ]);
    }

    public function testSimpleSwimmingFileFromFR910XT(): void
    {
        $this->convertAndParse('fit/swim-25m-lane.fit');

        $this->assertSame('2015-06-17 07:34', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(2116, $this->Container->ActivityData->Duration);
        $this->assertEquals(2354, $this->Container->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(1.95, $this->Container->ActivityData->Distance, PHP_FLOAT_EPSILON);

        $this->assertSame('fr910xt', $this->Container->Metadata->getCreator());
        $this->assertSame(2500, $this->Container->ActivityData->PoolLength);
        $this->assertSame(890, $this->Container->ActivityData->TotalStrokes);
        $this->assertEqualsWithDelta(25, $this->Container->ActivityData->AvgCadence, 0.5);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Strokes);
        $this->assertNotEmpty($this->Container->ContinuousData->StrokeType);

        $this->assertEmpty($this->Container->ContinuousData->Distance);

        $this->assertNotEquals(0, $this->Container->ContinuousData->Time[0]);
    }

    public function testSwimmingFileFromFenix3(): void
    {
        $this->convertAndParse('fit/swim-fenix-50m.fit');

        $this->assertSame('2015-07-18 08:29', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(3272, $this->Container->ActivityData->Duration);
        $this->assertEquals(3817, $this->Container->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(2.05, $this->Container->ActivityData->Distance, PHP_FLOAT_EPSILON);

        $this->assertSame('fenix3', $this->Container->Metadata->getCreator());
        $this->assertSame(5000, $this->Container->ActivityData->PoolLength);
        $this->assertSame(1750, $this->Container->ActivityData->TotalStrokes);
        $this->assertEqualsWithDelta(32, $this->Container->ActivityData->AvgCadence, 0.5);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Strokes);
        $this->assertNotEmpty($this->Container->ContinuousData->StrokeType);

        $this->assertEmpty($this->Container->ContinuousData->Distance);

        $this->assertEquals(
            [68, 68 + 80, 68 + 80 + 69, 68 + 80 + 69 + 86, 68 + 80 + 69 + 86 + 82, 68 + 80 + 69 + 86 + 82 + 91, 68 + 80 + 69 + 86 + 82 + 91 + 90, 68 + 80 + 69 + 86 + 82 + 91 + 90 + 98],
            array_slice($this->Container->ContinuousData->Time, 0, 8)
        );
    }

    #[\PHPUnit\Framework\Attributes\Group('dependsOnTimezoneDatabase')]
    public function testOutdoorSwimmingFileFromFR910XT(): void
    {
        $this->convertAndParse('fit/swim-outdoor.fit');

        $this->assertTrue($this->applyTimezoneLookup($this->Container, $this->createTimezoneLookup()), 'Timezone lookup could not be applied.');

        $this->assertSame('2011-10-15 14:31', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(-300, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(1007, $this->Container->ActivityData->Duration);
        $this->assertEquals(1007, $this->Container->ActivityData->ElapsedTime);
        $this->assertEqualsWithDelta(0.985, $this->Container->ActivityData->Distance, 0.001);

        $this->assertSame('fr910xt', $this->Container->Metadata->getCreator());
        $this->assertNull($this->Container->ActivityData->PoolLength);
        $this->assertSame(424, $this->Container->ActivityData->TotalStrokes);
        $this->assertEqualsWithDelta(25, $this->Container->ActivityData->AvgCadence, 0.5);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
    }

    public function testFileWithHRVData(): void
    {
        $this->convertAndParse('fit/HRV-example.fit');

        $this->assertSame('2015-06-13 11:03', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertNotEmpty($this->Container->RRIntervals);

        $this->assertEmpty($this->Container->ContinuousData->Distance);
    }

    public function testFileWithPowerDataFromEdge810(): void
    {
        $this->convertAndParse('fit/with-power.fit');

        $this->assertSame('2015-07-29 15:23', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(3600 + 18 * 60 + 9, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(39.023, $this->Container->ActivityData->Distance, 0.001);
        $this->assertSame('edge810', $this->Container->Metadata->getCreator());

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Temperature);
        $this->assertNotEmpty($this->Container->ContinuousData->Power);

        $this->assertEqualsWithDelta(47.64, $this->Container->FitDetails->VO2maxEstimate, PHP_FLOAT_EPSILON);
    }

    public function testMultisportTriathlonFileFromFenix3(): void
    {
        $this->convertAndParse('fit/multisport-triathlon-fenix3.fit');

        $this->assertCount(5, $this->Containers);

        $this->assertEquals('swimming', $this->Containers[0]->Metadata->getSportName());
        $this->assertSame('2015-08-09 09:13', gmdate('Y-m-d H:i', $this->Containers[0]->Metadata->getTimestamp()));
        $this->assertEquals(120, $this->Containers[0]->Metadata->getTimezoneOffset());
        $this->assertEquals(2033, $this->Containers[0]->ActivityData->Duration);
        $this->assertEqualsWithDelta(1.526, $this->Containers[0]->ActivityData->Distance, 0.001);
        $this->assertNotEmpty($this->Containers[0]->ContinuousData->Distance);
        $this->assertNotEmpty($this->Containers[0]->ContinuousData->Cadence);

        $this->assertEquals('transition', $this->Containers[1]->Metadata->getSportName());
        $this->assertSame('2015-08-09 09:48', gmdate('Y-m-d H:i', $this->Containers[1]->Metadata->getTimestamp()));
        $this->assertEquals(120, $this->Containers[1]->Metadata->getTimezoneOffset());
        $this->assertEquals(165, $this->Containers[1]->ActivityData->Duration);
        $this->assertEqualsWithDelta(165, end($this->Containers[1]->ContinuousData->Time), 1);
        $this->assertEqualsWithDelta(0.367, $this->Containers[1]->ActivityData->Distance, 0.001);

        $this->assertEquals('cycling', $this->Containers[2]->Metadata->getSportName());
        $this->assertSame('2015-08-09 09:51', gmdate('Y-m-d H:i', $this->Containers[2]->Metadata->getTimestamp()));
        $this->assertEquals(120, $this->Containers[2]->Metadata->getTimezoneOffset());
        $this->assertEquals(4455, $this->Containers[2]->ActivityData->Duration);
        $this->assertEqualsWithDelta(4451, end($this->Containers[2]->ContinuousData->Time), 5);
        $this->assertEqualsWithDelta(40.261, $this->Containers[2]->ActivityData->Distance, 0.001);
        $this->assertNotEmpty($this->Containers[2]->ContinuousData->Distance);
        $this->assertNotEmpty($this->Containers[2]->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Containers[2]->ContinuousData->Altitude);

        $this->assertEquals('transition', $this->Containers[3]->Metadata->getSportName());
        $this->assertSame('2015-08-09 11:05', gmdate('Y-m-d H:i', $this->Containers[3]->Metadata->getTimestamp()));
        $this->assertEquals(120, $this->Containers[3]->Metadata->getTimezoneOffset());
        $this->assertEquals(109, $this->Containers[3]->ActivityData->Duration);
        $this->assertEqualsWithDelta(109, end($this->Containers[3]->ContinuousData->Time), 1);
        $this->assertEqualsWithDelta(0.419, $this->Containers[3]->ActivityData->Distance, 0.001);

        $this->assertEquals('running', $this->Containers[4]->Metadata->getSportName());
        $this->assertSame('2015-08-09 11:07', gmdate('Y-m-d H:i', $this->Containers[4]->Metadata->getTimestamp()));
        $this->assertEquals(120, $this->Containers[4]->Metadata->getTimezoneOffset());
        $this->assertEquals(2381, $this->Containers[4]->ActivityData->Duration);
        $this->assertEqualsWithDelta(2381, end($this->Containers[4]->ContinuousData->Time), 5);
        $this->assertEqualsWithDelta(9.317, $this->Containers[4]->ActivityData->Distance, 0.001);
        $this->assertNotEmpty($this->Containers[4]->ContinuousData->Distance);
        $this->assertNotEmpty($this->Containers[4]->ContinuousData->Cadence);
        $this->assertNotEmpty($this->Containers[4]->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Containers[4]->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Containers[4]->ContinuousData->GroundContactTime);
        $this->assertNotEmpty($this->Containers[4]->ContinuousData->VerticalOscillation);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1991
     */
    public function testMultisessionThatStopsDirectlyAfterTransition(): void
    {
        $this->convertAndParse('fit/Multisession-stop-after-transition.fit', true, false);

        $this->assertCount(5, $this->Containers);

        $this->assertEquals('running', $this->Containers[0]->Metadata->getSportName());
        $this->assertSame('2016-04-17 09:44', gmdate('Y-m-d H:i', $this->Containers[0]->Metadata->getTimestamp()));
        $this->assertEquals(1134, $this->Containers[0]->ActivityData->Duration);
        $this->assertEqualsWithDelta(4.460, $this->Containers[0]->ActivityData->Distance, 0.001);

        $this->assertEquals('transition', $this->Containers[1]->Metadata->getSportName());
        $this->assertSame('2016-04-17 10:03', gmdate('Y-m-d H:i', $this->Containers[1]->Metadata->getTimestamp()));
        $this->assertEquals(130, $this->Containers[1]->ActivityData->Duration);
        $this->assertEqualsWithDelta(0.266, $this->Containers[1]->ActivityData->Distance, 0.001);

        $this->assertEquals('cycling', $this->Containers[2]->Metadata->getSportName());
        $this->assertSame('2016-04-17 10:05', gmdate('Y-m-d H:i', $this->Containers[2]->Metadata->getTimestamp()));
        $this->assertEquals(2692, $this->Containers[2]->ActivityData->Duration);
        $this->assertEqualsWithDelta(23.572, $this->Containers[2]->ActivityData->Distance, 0.001);

        $this->assertEquals('transition', $this->Containers[3]->Metadata->getSportName());
        $this->assertSame('2016-04-17 10:50', gmdate('Y-m-d H:i', $this->Containers[3]->Metadata->getTimestamp()));
        $this->assertEquals(134, $this->Containers[3]->ActivityData->Duration);
        $this->assertEqualsWithDelta(0.193, $this->Containers[3]->ActivityData->Distance, 0.001);

        $this->assertEquals('running', $this->Containers[4]->Metadata->getSportName());
        $this->assertSame('2016-04-17 10:52', gmdate('Y-m-d H:i', $this->Containers[4]->Metadata->getTimestamp()));
        $this->assertEquals(544, $this->Containers[4]->ActivityData->Duration);
        $this->assertEqualsWithDelta(2.083, $this->Containers[4]->ActivityData->Distance, 0.001);
    }

    public function testOsynceTimeProblem(): void
    {
        $this->convertAndParse('fit/osynce-stop-bug.fit');

        $this->assertSame('2015-11-04 17:06', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());
        $this->assertSame('osynce', $this->Container->Metadata->getCreator());

        $this->assertEquals(2826, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(2826, end($this->Container->ContinuousData->Time), 1);
        $this->assertEqualsWithDelta(15.536, $this->Container->ActivityData->Distance, 0.001);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Temperature);

        $this->checkThatTimeIsStrictIncreasing();
    }

    public function testNewRunningDynamicsFromFenix3(): void
    {
        $this->convertAndParse('fit/with-new-dynamics.fit');

        $this->assertSame('2015-11-21 09:25', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(8270, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(23.509, $this->Container->ActivityData->Distance, 0.001);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
        $this->assertNotEmpty($this->Container->ContinuousData->GroundContactTime);
        $this->assertNotEmpty($this->Container->ContinuousData->GroundContactBalance);

        $this->assertEqualsWithDelta(5199, $this->Container->ActivityData->AvgGroundContactBalance, 0.5);
        $this->assertEqualsWithDelta(3.6, $this->Container->FitDetails->TrainingEffect, PHP_FLOAT_EPSILON);
    }

    public function testDataFromFR70WithCompressedSpeedDistance(): void
    {
        $this->convertAndParse('fit/FR70-intervals.fit');

        $this->assertSame('2013-05-27 08:52', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEquals(3163, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(6.240, $this->Container->ActivityData->Distance, 0.001);

        $this->assertEqualsWithDelta(130, $this->Container->ActivityData->AvgHeartRate, 0.5);
        $this->assertSame(172, $this->Container->ActivityData->MaxHeartRate);

        $this->assertNull($this->Container->FitDetails->TrainingEffect);
        $this->assertNull($this->Container->FitDetails->PerformanceCondition);
        $this->assertNull($this->Container->FitDetails->PerformanceConditionEnd);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);

        $this->assertNull($this->Container->FitDetails->TotalAscent);
        $this->assertNull($this->Container->FitDetails->TotalDescent);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1798
     */
    public function testDataFromFR630WithFurtherRunningDataLikeLactateThreshold(): void
    {
        $this->convertAndParse('fit/FR630-with-lth.fit');

        $this->assertSame('2015-11-27 21:02', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());
        $this->assertSame('fr630', $this->Container->Metadata->getCreator());

        $this->assertEquals(819, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(2.029, $this->Container->ActivityData->Distance, 0.001);

        $this->assertEqualsWithDelta(40.58, $this->Container->FitDetails->VO2maxEstimate, PHP_FLOAT_EPSILON);
        $this->assertSame(1307, $this->Container->FitDetails->RecoveryTime);
        $this->assertEqualsWithDelta(3.2, $this->Container->FitDetails->TrainingEffect, PHP_FLOAT_EPSILON);
        $this->assertSame(100, $this->Container->FitDetails->PerformanceCondition);
        $this->assertSame(98, $this->Container->FitDetails->PerformanceConditionEnd);

        $this->assertNull($this->Container->FitDetails->HrvAnalysis);

        $this->assertSame(163, $this->Container->FitDetails->LactateThresholdHR);
        $this->assertSame(2.58, $this->Container->FitDetails->LactateThresholdPace);

        $this->assertSame(22, $this->Container->FitDetails->TotalAscent);
        $this->assertSame(38, $this->Container->FitDetails->TotalDescent);
    }

    public function testDataFromFR265WithFurtherRunningDataLikeSelfEvaluationFeeling(): void
    {
        $this->convertAndParse('fit/FR265-with-self-evaluation.fit');

        $this->assertSame('2026-08-02 16:39', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());
        $this->assertSame('fr265_large', $this->Container->Metadata->getCreator());
        $this->assertSame('Basis', $this->Container->Metadata->getDescription());
        $this->assertStringContainsString('Workout name: Basis', $this->Container->Metadata->getNotes());

        $this->assertEquals(2724, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(6.753, $this->Container->ActivityData->Distance, 0.001);

        $this->assertSame(SelfEvaluationFeeling::Normal->value, $this->Container->FitDetails->SelfEvaluationFeeling);
        $this->assertSame([101, 121, 141, 161, 181, 201], $this->Container->ActivityData->HeartRateZoneBounds);
        $this->assertSame(31, $this->Container->ActivityData->AvgTemperature);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1886
     */
    public function testDataFromSuuntoAmbitPeakWithoutFinalLap(): void
    {
        $this->convertAndParse('fit/Suunto-Ambit-3-Peak-without-final-lap.fit');

        $this->assertSame('2016-06-29 17:43', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());
        $this->assertSame('suunto', $this->Container->Metadata->getCreator());

        $this->assertEquals(4961, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(15.220, $this->Container->ActivityData->Distance, 0.001);

        $this->assertCount(22, $this->Container->Rounds);
        $this->assertEquals(4961, $this->Container->Rounds->getTotalDuration());
        $this->assertEqualsWithDelta(15.220, $this->Container->Rounds->getTotalDistance(), PHP_FLOAT_EPSILON);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1917
     */
    public function testThatIrregularTimestampsAreIgnored(): void
    {
        $this->convertAndParse('fit/One-second-jump-to-past.fit');

        $this->assertSame('fenix2', $this->Container->Metadata->getCreator());

        $this->assertEquals(7115, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(42.801, $this->Container->ActivityData->Distance, 0.001);

        $this->checkThatTimeIsStrictIncreasing();
    }

    public function testRecordIsImportedWhenDeveloperFieldHasNoNativeMessageNumber(): void
    {
        $this->parseConvertedFit(
            "= TYPE=0 NAME=file_id NUMBER=0\n--- time_created=0=2026-01-10T09:00:00Z\n--- type=4=activity\n==\n"
            . "= TYPE=0 NAME=field_description NUMBER=206\n--- developer_data_index=0=0\n--- field_definition_number=3=3\n--- field_name=\"draft_percent\"\n==\n"
            . "= TYPE=0 NAME=record NUMBER=20\n--- timestamp=0=2026-01-10T09:00:05Z\n--- power=180=180 watts\n--- 0_3_draft_percent=12=12\n==\n"
        );

        $this->assertSame([180], $this->Container->ContinuousData->Power);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1919
     */
    public function testDeveloperFieldsFromDisabledMoxy(): void
    {
        $this->convertAndParse('fit/Fenix-3-with-inactive-Moxy.fit');

        $this->assertSame('fenix3', $this->Container->Metadata->getCreator());

        $this->assertEquals(1401, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(3.60, $this->Container->ActivityData->Distance, 0.01);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
        $this->assertNotEmpty($this->Container->ContinuousData->Temperature);
        $this->assertNotEmpty($this->Container->ContinuousData->GroundContactTime);
        $this->assertNotEmpty($this->Container->ContinuousData->GroundContactBalance);
        $this->assertNotEmpty($this->Container->ContinuousData->VerticalOscillation);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1919
     */
    public function testDeveloperFieldsFromStryd(): void
    {
        $this->convertAndParse('fit/FR920xt-with-Stryd.fit');

        $this->assertSame('fr920xt', $this->Container->Metadata->getCreator());

        $this->assertEquals(1931, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(7.255, $this->Container->ActivityData->Distance, 0.001);

        $this->assertEqualsWithDelta(214, $this->Container->ActivityData->AvgGroundContactTime, 0.5);
        $this->assertEqualsWithDelta(97, $this->Container->ActivityData->AvgVerticalOscillation, 0.5);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->Latitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Longitude);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
        $this->assertNotEmpty($this->Container->ContinuousData->GroundContactTime);
        $this->assertNotEmpty($this->Container->ContinuousData->VerticalOscillation);
    }

    public function testDeveloperFieldsFromMoxy(): void
    {
        $this->convertAndParse('fit/moxy-2sensors.fit');

        $this->assertEquals(83, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(0.117, $this->Container->ActivityData->Distance, 0.001);

        $this->assertEquals(
            [57, 57, 57, 56, 57, 57, 58, 58, 59, 59],
            array_slice($this->Container->ContinuousData->MuscleOxygenation, 0, 10)
        );
        $this->assertEquals(
            [51, 51, 51, 52, 52, 52, 53, 53, 53, 53],
            array_slice($this->Container->ContinuousData->MuscleOxygenation_2, 0, 10)
        );

        $this->assertEquals(
            [1231, 1231, 1231, 1231, 1229, 1229, 1227, 1227, 1225, 1225],
            array_slice($this->Container->ContinuousData->TotalHaemoglobin, 0, 10)
        );
        $this->assertEquals(
            [1277, 1277, 1277, 1277, 1277, 1277, 1276, 1276, 1275, 1275],
            array_slice($this->Container->ContinuousData->TotalHaemoglobin_2, 0, 10)
        );
    }

    public function testDeveloperFieldsFromMoxyByFR735(): void
    {
        $this->convertAndParse('fit/moxy-fr735.fit');

        $this->assertEquals(61, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(0.100, $this->Container->ActivityData->Distance, 0.001);
        $this->assertEqualsWithDelta(61, $this->Container->ActivityData->AvgCadence, 0.5);

        $this->assertNotEmpty($this->Container->ContinuousData->MuscleOxygenation);
        $this->assertEmpty($this->Container->ContinuousData->MuscleOxygenation_2);
        $this->assertNotEmpty($this->Container->ContinuousData->TotalHaemoglobin);
        $this->assertEmpty($this->Container->ContinuousData->TotalHaemoglobin_2);

        $this->assertEquals(
            [57, 0, 62, 64, 63],
            array_slice($this->Container->ContinuousData->MuscleOxygenation, 0, 5)
        );
        $this->assertEquals(
            [1249, 0, 1245, 1234, 1233],
            array_slice($this->Container->ContinuousData->TotalHaemoglobin, 0, 5)
        );
    }

    public function testThatBadTrainingEffectValuesAreIgnored(): void
    {
        $this->convertAndParse('fit/Zwift-bad-training-effect.fit');

        $this->assertEquals(2764, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(16.721, $this->Container->ActivityData->Distance, 0.001);

        $this->assertNull($this->Container->FitDetails->TrainingEffect);
    }

    public function testDeveloperFieldsInSwimFileFromDaniel(): void
    {
        $this->convertAndParse('fit/swim-via-iq.fit');

        $this->assertEquals(83, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(0.15, $this->Container->ActivityData->Distance, 0.001);
        $this->assertSame(2500, $this->Container->ActivityData->PoolLength);
    }

    public function testDeveloperFieldsInPoolSwimFileFromDaniel(): void
    {
        $this->convertAndParse('fit/swim-pool-via-iq.fit');

        $this->assertEquals(2095, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(1.25, $this->Container->ActivityData->Distance, 0.001);
        $this->assertSame(2500, $this->Container->ActivityData->PoolLength);

        $this->assertNotEmpty($this->Container->ContinuousData->Time);
        $this->assertNotEmpty($this->Container->ContinuousData->Distance);

        $this->checkExpectedRoundData([
            [0, 0.25],
            [0, 0.25],
            [0, 0.25],
            [0, 0.25],
            [0, 0.15],
            [0, 0.10],
        ], 500);
    }

    public function testDeveloperFieldsInNewFormatFromMoxy(): void
    {
        $this->convertAndParse('fit/moxy-float.fit');

        $this->assertNotEmpty($this->Container->ContinuousData->MuscleOxygenation);
        $this->assertEmpty($this->Container->ContinuousData->MuscleOxygenation_2);
        $this->assertNotEmpty($this->Container->ContinuousData->TotalHaemoglobin);
        $this->assertEmpty($this->Container->ContinuousData->TotalHaemoglobin_2);

        $this->assertEquals(
            [0, 36, 36, 37, 37, 38, 38, 38, 38, 38],
            array_slice($this->Container->ContinuousData->MuscleOxygenation, 0, 10)
        );

        $this->assertEquals(
            [0, 1309, 1309, 1310, 1310, 1310, 1310, 1311, 1311, 1314],
            array_slice($this->Container->ContinuousData->TotalHaemoglobin, 0, 10)
        );
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/2066
     */
    public function testThatZerosInCadenceAreIgnoredForAverage(): void
    {
        $this->convertAndParse('fit/IPBike-cadence.fit');

        $this->assertNotEmpty($this->Container->ContinuousData->Cadence);
        $this->assertEqualsWithDelta(76, $this->Container->ActivityData->AvgCadence, 0.5);
    }

    public function testThatLeadingNullAltitudeIsReplaced(): void
    {
        $this->convertAndParse('fit/invalid-altitude-and-empty-record-at-end.fit');

        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);
        $this->assertNotNull($this->Container->ContinuousData->Altitude[0]);
        $this->assertEquals($this->Container->ContinuousData->Altitude[1], $this->Container->ContinuousData->Altitude[0]);
        $this->assertNotNull(end($this->Container->ContinuousData->Altitude));
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/2077
     */
    public function testThatTimeJumpIsHandledCorrectly(): void
    {
        $this->convertAndParse('fit/time-jump.fit');

        $this->assertEquals(3389, $this->Container->ActivityData->Duration);
        $this->assertEquals(3389, $this->Container->ActivityData->ElapsedTime);

        $this->assertEqualsWithDelta(3389, end($this->Container->ContinuousData->Time), 10);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/2253
     */
    public function testThatGarminRunPowerIsReadFromDeveloperFields(): void
    {
        $this->convertAndParse('fit/garmin-runPower.fit');

        $this->assertNotEmpty($this->Container->ContinuousData->Power);
        $this->assertEqualsWithDelta(360, $this->Container->ActivityData->AvgPower, 5);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/2253
     */
    public function testThatGarminRunPowerIsReadFromDeveloperFieldsIfDeveloperDataIndexIsNotZero(): void
    {
        $this->convertAndParse('fit/garmin-runPower-2.fit');

        $this->assertNotEmpty($this->Container->ContinuousData->Power);
        $this->assertEqualsWithDelta(335, $this->Container->ActivityData->AvgPower, 5);
    }

    public function testRunScribeDataForAdditionalFields(): void
    {
        $this->convertAndParse('fit/Fenix-3-with-runscribe-v1-38.fit');

        $this->assertNotEmpty($this->Container->ContinuousData->ImpactGsLeft);
        $this->assertNotEmpty($this->Container->ContinuousData->ImpactGsRight);
        $this->assertNotEmpty($this->Container->ContinuousData->BrakingGsLeft);
        $this->assertNotEmpty($this->Container->ContinuousData->BrakingGsRight);
        $this->assertNotEmpty($this->Container->ContinuousData->FootstrikeTypeLeft);
        $this->assertNotEmpty($this->Container->ContinuousData->FootstrikeTypeRight);
        $this->assertNotEmpty($this->Container->ContinuousData->PronationExcursionLeft);
        $this->assertNotEmpty($this->Container->ContinuousData->PronationExcursionRight);

        $this->assertEqualsWithDelta(11.3, $this->Container->ActivityData->AvgImpactGsLeft, 0.1);
        $this->assertEqualsWithDelta(10.7, $this->Container->ActivityData->AvgImpactGsRight, 0.1);
        $this->assertEqualsWithDelta(12.2, $this->Container->ActivityData->AvgBrakingGsLeft, 0.1);
        $this->assertEqualsWithDelta(12.5, $this->Container->ActivityData->AvgBrakingGsRight, 0.1);
        $this->assertEqualsWithDelta(11.9, $this->Container->ActivityData->AvgFootstrikeTypeLeft, 0.1);
        $this->assertEqualsWithDelta(10.1, $this->Container->ActivityData->AvgFootstrikeTypeRight, 0.1);
        $this->assertEqualsWithDelta(-10.0, $this->Container->ActivityData->AvgPronationExcursionLeft, 0.1);
        $this->assertEqualsWithDelta(-7.0, $this->Container->ActivityData->AvgPronationExcursionRight, 0.1);
    }

    public function testRunScribeDataFromPlusDatafieldForAdditionalFields(): void
    {
        $this->convertAndParse('fit/FR920xt-with-runscribe-plus.fit');

        $this->assertNotEmpty($this->Container->ContinuousData->ImpactGsLeft);
        $this->assertNotEmpty($this->Container->ContinuousData->ImpactGsRight);
        $this->assertNotEmpty($this->Container->ContinuousData->BrakingGsLeft);
        $this->assertNotEmpty($this->Container->ContinuousData->BrakingGsRight);
        $this->assertNotEmpty($this->Container->ContinuousData->FootstrikeTypeLeft);
        $this->assertNotEmpty($this->Container->ContinuousData->FootstrikeTypeRight);
        $this->assertNotEmpty($this->Container->ContinuousData->PronationExcursionLeft);
        $this->assertNotEmpty($this->Container->ContinuousData->PronationExcursionRight);

        $this->assertEqualsWithDelta(13.1, $this->Container->ActivityData->AvgImpactGsLeft, 0.1);
        $this->assertEqualsWithDelta(13.7, $this->Container->ActivityData->AvgImpactGsRight, 0.1);
        $this->assertEqualsWithDelta(7.3, $this->Container->ActivityData->AvgBrakingGsLeft, 0.1);
        $this->assertEqualsWithDelta(8.0, $this->Container->ActivityData->AvgBrakingGsRight, 0.1);
        $this->assertEqualsWithDelta(1.4, $this->Container->ActivityData->AvgFootstrikeTypeLeft, 0.1);
        $this->assertEqualsWithDelta(1.9, $this->Container->ActivityData->AvgFootstrikeTypeRight, 0.1);
        $this->assertEqualsWithDelta(-12.6, $this->Container->ActivityData->AvgPronationExcursionLeft, 0.1);
        $this->assertEqualsWithDelta(-10.2, $this->Container->ActivityData->AvgPronationExcursionRight, 0.1);

        $this->assertEqualsWithDelta(253, $this->Container->ActivityData->AvgGroundContactTime, 0.5);
        $this->assertEqualsWithDelta(4940, $this->Container->ActivityData->AvgGroundContactBalance, 0.5);

        $this->assertEquals([652, 653, 654, 658, 655, 510, 328], array_slice($this->Container->ContinuousData->GroundContactTime, 0, 7));
        $this->assertEquals([5027, 5031, 5023, 5034, 5053, 4975, 4975], array_slice($this->Container->ContinuousData->GroundContactBalance, 0, 7));
    }

    public function testEmptyHeartRateSeries(): void
    {
        $this->convertAndParse('fit/hr-only-zeros.fit');

        $this->assertEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertEmpty($this->Container->ActivityData->AvgHeartRate, 'TODO: check empty or null - test was assertNull() before type hinting!');
        $this->assertNull($this->Container->ActivityData->MaxHeartRate);
    }

    public function testRunScribeDataViaSupport001885(): void
    {
        $this->convertAndParse('fit/support-001885-rs-pronation.fit');

        $this->assertNotEmpty($this->Container->ContinuousData->ImpactGsLeft);
        $this->assertNotEmpty($this->Container->ContinuousData->ImpactGsRight);
        $this->assertNotEmpty($this->Container->ContinuousData->BrakingGsLeft);
        $this->assertNotEmpty($this->Container->ContinuousData->BrakingGsRight);
        $this->assertNotEmpty($this->Container->ContinuousData->FootstrikeTypeLeft);
        $this->assertNotEmpty($this->Container->ContinuousData->FootstrikeTypeRight);
        $this->assertNotEmpty($this->Container->ContinuousData->PronationExcursionLeft);
        $this->assertNotEmpty($this->Container->ContinuousData->PronationExcursionRight);

        $this->assertNotNull($this->Container->ActivityData->AvgPronationExcursionLeft);
        $this->assertNotNull($this->Container->ActivityData->AvgPronationExcursionRight);
    }

    public function testEmptyRunScribeData(): void
    {
        $this->convertAndParse('fit/Fenix-3-with-empty-runscribe.fit');

        $this->assertEmpty($this->Container->ContinuousData->ImpactGsLeft);
        $this->assertEmpty($this->Container->ContinuousData->ImpactGsRight);
        $this->assertEmpty($this->Container->ContinuousData->BrakingGsLeft);
        $this->assertEmpty($this->Container->ContinuousData->BrakingGsRight);
        $this->assertEmpty($this->Container->ContinuousData->FootstrikeTypeLeft);
        $this->assertEmpty($this->Container->ContinuousData->FootstrikeTypeRight);
        $this->assertEmpty($this->Container->ContinuousData->PronationExcursionLeft);
        $this->assertEmpty($this->Container->ContinuousData->PronationExcursionRight);

        $this->assertNull($this->Container->ActivityData->AvgPronationExcursionLeft);
        $this->assertNull($this->Container->ActivityData->AvgPronationExcursionRight);
    }

    #[DataProvider('provideForerunner945Names')]
    public function testPerformanceConditionFromGarminForerunner945(string $product): void
    {
        $path = sys_get_temp_dir() . '/' . bin2hex(random_bytes(8)) . '.fittemp';
        $this->FilesToClear[] = $path;
        file_put_contents($path, implode(PHP_EOL, [
            'SUCCESS',
            '= TYPE=0 NAME=device_info NUMBER=23',
            '--- garmin_product=' . $product,
            '--- device_index=0=0',
            '==',
            '= TYPE=1 NAME=event NUMBER=21',
            '--- event=39=39',
            '--- data=104=104',
            '==',
            '',
        ]));

        $this->Parser->setFileName($path);
        $this->Parser->parse();

        $fitDetails = $this->Parser->getActivityDataContainer()->FitDetails;
        $this->assertSame(104, $fitDetails->PerformanceCondition);
        $this->assertNull($fitDetails->HrvAnalysis);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideForerunner945Names(): iterable
    {
        yield 'name from the FIT decoder' => ['3113=fr945'];
        yield 'numeric device identifier' => ['3113=3113'];
    }

    #[TestWith(['fit/with-new-dynamics.fit', 48.09])]
    #[TestWith(['fit/FR265-with-self-evaluation.fit', 47.01])]
    public function testVO2maxIsTheValueAfterTheActivity(string $file, float $expected): void
    {
        $this->convertAndParse($file);

        $this->assertSame($expected, $this->Container->FitDetails->VO2maxEstimate);
    }

    #[TestWith(['fit/time-jump.fit', 50.67])]
    #[TestWith(['fit/with-power.fit', 47.64])]
    public function testVO2maxBeforeTheActivityIsUsedWithoutNewValue(string $file, float $expected): void
    {
        $this->convertAndParse($file);

        $this->assertSame($expected, $this->Container->FitDetails->VO2maxEstimate);
    }

    public function testPerformanceConditionFromGarminForerunner735XT(): void
    {
        $this->convertAndParse('fit/FR735XT-with-performance-condition.fit');

        $this->assertEquals(2671, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(10.194, $this->Container->ActivityData->Distance, 0.001);

        $this->assertEqualsWithDelta(63.59, $this->Container->FitDetails->VO2maxEstimate, PHP_FLOAT_EPSILON);
        $this->assertSame(1842, $this->Container->FitDetails->RecoveryTime);
        $this->assertEqualsWithDelta(3.6, $this->Container->FitDetails->TrainingEffect, PHP_FLOAT_EPSILON);
        $this->assertSame(107, $this->Container->FitDetails->PerformanceCondition);
        $this->assertSame(98, $this->Container->FitDetails->PerformanceConditionEnd);

        $this->assertNull($this->Container->FitDetails->HrvAnalysis);
    }

    #[DataProvider('daylightSavingChangeProvider')]
    public function testDaylightSavingChangeDoesNotAffectTimes(string $start, string $expectedLocalStart, int $expectedOffset): void
    {
        $time = new DateTimeImmutable($start);
        $records = '';

        for ($i = 0; $i < 5; ++$i) {
            $records .= sprintf(
                "= TYPE=6 NAME=record NUMBER=20\n--- timestamp=%d=%s\n--- heart_rate=120=120 bpm\n==\n",
                $i,
                $time->modify(sprintf('+%d minutes', $i))->format('Y-m-d\TH:i:s\Z')
            );
        }

        $this->parseConvertedFit(sprintf(
            "= TYPE=0 NAME=file_id NUMBER=0\n--- time_created=0=%1\$s\n--- type=4=activity\n==\n= TYPE=2 NAME=event NUMBER=21\n--- timestamp=0=%1\$s\n--- event=0=timer\n--- event_type=0=start\n==\n%2\$s",
            $start,
            $records
        ));

        $this->assertSame($expectedLocalStart, gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame($expectedOffset, $this->Container->Metadata->getTimezoneOffset());
        $this->assertSame([0, 60, 120, 180, 240], $this->Container->ContinuousData->Time);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function daylightSavingChangeProvider(): iterable
    {
        yield 'start of daylight saving time' => ['2026-03-29T00:58:00Z', '2026-03-29 01:58', 60];
        yield 'end of daylight saving time' => ['2026-10-25T00:58:00Z', '2026-10-25 02:58', 120];
    }

    public function testStartEventDeterminesTimezoneOffsetWithoutCreationTime(): void
    {
        $this->parseConvertedFit(
            "= TYPE=0 NAME=file_id NUMBER=0\n--- type=4=activity\n==\n"
            . "= TYPE=2 NAME=event NUMBER=21\n--- timestamp=0=2026-06-01T10:00:00Z\n--- event=0=timer\n--- event_type=0=start\n==\n"
            . "= TYPE=6 NAME=record NUMBER=20\n--- timestamp=0=2026-06-01T10:00:05Z\n--- heart_rate=120=120 bpm\n==\n"
        );

        $this->assertSame('2026-06-01 12:00', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());
        $this->assertSame([5], $this->Container->ContinuousData->Time);
    }

    public function testAverageTemperatureOfZeroDegreesIsPreferredOverBatteryTemperature(): void
    {
        $this->parseConvertedFit(
            "= TYPE=0 NAME=file_id NUMBER=0\n--- time_created=0=2026-01-10T09:00:00Z\n--- type=4=activity\n==\n"
            . "= TYPE=1 NAME=battery NUMBER=104\n--- temperature=21=21 deg.C\n==\n"
            . "= TYPE=2 NAME=session NUMBER=18\n--- timestamp=0=2026-01-10T09:10:00Z\n--- start_time=0=2026-01-10T09:00:00Z\n--- avg_temperature=0=0 deg.C\n==\n"
        );

        $this->assertSame(0, $this->Container->ActivityData->AvgTemperature);
    }

    /**
     * @return iterable<string, array{string, InternalSport, string}>
     */
    public static function sportProvider(): iterable
    {
        yield 'sport without sub-sport' => ["--- sport=15=rowing\n", InternalSport::Rowing, 'rowing'];
        yield 'elliptical as generic sport' => ["--- sport=0=generic\n--- sub_sport=15=elliptical\n", InternalSport::Generic, 'generic'];
        yield 'bouldering' => ["--- sport=31=rock_climbing\n--- sub_sport=69=bouldering\n", InternalSport::Bouldering, 'Bouldering'];
        yield 'indoor climbing' => ["--- sport=31=rock_climbing\n--- sub_sport=68=indoor_climbing\n", InternalSport::ClimbingIndoor, 'Indoor Climbing'];
    }

    #[DataProvider('sportProvider')]
    public function testSportOfSession(string $fields, InternalSport $expectedSport, string $expectedName): void
    {
        $this->parseConvertedFit(
            "= TYPE=0 NAME=file_id NUMBER=0\n--- time_created=0=2026-01-10T09:00:00Z\n--- type=4=activity\n==\n"
            . "= TYPE=1 NAME=session NUMBER=18\n--- timestamp=0=2026-01-10T09:10:00Z\n--- start_time=0=2026-01-10T09:00:00Z\n" . $fields . "==\n"
        );

        $this->assertSame($expectedSport, $this->Container->Metadata->getInternalSport());
        $this->assertSame($expectedName, $this->Container->Metadata->getSportName());
    }

    #[DataProvider('titleProvider')]
    public function testTitle(string $messages, string $expectedTitle): void
    {
        $this->parseConvertedFit("= TYPE=0 NAME=file_id NUMBER=0\n--- time_created=0=2026-01-10T09:00:00Z\n--- type=4=activity\n==\n" . $messages);

        $this->assertSame($expectedTitle, $this->Container->Metadata->getDescription());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function titleProvider(): iterable
    {
        $workout = "= TYPE=0 NAME=workout NUMBER=26\n--- wkt_name=\"Intervals\"\n==\n";
        $session = static fn (string $field): string => "= TYPE=0 NAME=session NUMBER=18\n--- timestamp=0=2026-01-10T09:10:00Z\n--- start_time=0=2026-01-10T09:00:00Z\n" . $field . "==\n";

        yield 'no title' => [$session(''), ''];
        yield 'developer field' => [$session("--- 0_0_UUID=\"cf993e0f\"\n--- 0_1_Title=\"Paris Classic\"\n--- 0_2_CurrentRouteId=133=133\n"), 'Paris Classic'];
        yield 'other index and lower case' => [$session("--- 2_14_title=\"Paris Classic\"\n"), 'Paris Classic'];
        yield 'equals sign and quotes' => [$session("--- 0_1_Title=\"5 km = \"easy\"\"\n"), '5 km = "easy"'];
        yield 'several equals signs' => [$session("--- 0_1_Title=\"a=b=c\"\n"), 'a=b=c'];
        yield 'other field that contains the word' => [$session("--- 0_1_Subtitle=\"Paris Classic\"\n"), ''];
        yield 'workout' => [$workout . $session(''), 'Intervals'];
        yield 'empty developer field after workout' => [$workout . $session("--- 0_1_Title=\"\"\n"), 'Intervals'];
        yield 'developer field after workout' => [$workout . $session("--- 0_1_Title=\"Paris Classic\"\n"), 'Paris Classic'];
        yield 'developer field before workout' => [$session("--- 0_1_Title=\"Paris Classic\"\n") . $workout, 'Paris Classic'];
    }

    public function testExercisesOfStrengthTrainingSets(): void
    {
        $this->parseConvertedFit(
            "= TYPE=0 NAME=file_id NUMBER=0\n--- time_created=0=2026-01-10T09:00:00Z\n--- type=4=activity\n==\n"
            . "= TYPE=1 NAME=set NUMBER=225\n--- duration=60000=60.000 s\n--- type=1=active\n--- category=10=10\n--- category_subtype=1=1\n--- repetitions=12=12\n==\n"
            . "= TYPE=1 NAME=set NUMBER=225\n--- duration=30000=30.000 s\n--- type=0=rest\n==\n"
            . "= TYPE=1 NAME=set NUMBER=225\n--- duration=60000=60.000 s\n--- type=1=active\n--- category=9=9\n==\n"
        );

        $this->assertEquals(
            [
                (object) [
                    'excercise' => 'barbell_hip_thrust_with_bench',
                    'repetitions' => 12,
                ],
                (object) [],
                (object) [
                    'excercise' => 'flye',
                ],
            ],
            $this->Container->ActivityData->SplitsAdditional['data'] ?? null
        );
    }

    public function testMissingFileIsRejected(): void
    {
        $this->Parser->setFileName('/does/not/exist.fittemp');

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIsOrContains("can't be opened for reading");

        $this->Parser->parse();
    }

    public function testFileThatIsNotTheOutputOfTheConverterIsRejected(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'fit');
        $this->FilesToClear[] = $file;
        file_put_contents($file, "fit-decoder: invalid file header\nsecond line\n");
        $this->Parser->setFileName($file);

        $this->expectException(UnsupportedFileException::class);
        $this->expectExceptionMessageIsOrContains('First line was "fit-decoder: invalid file header"');

        $this->Parser->parse();
    }

    private function parseConvertedFit(string $content): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'fit');
        $this->FilesToClear[] = $file;
        file_put_contents($file, "SUCCESS\n" . $content);

        $this->Parser->setFileName($file);
        $this->Parser->parse();

        $this->setContainerFrom($this->Parser);
    }

    #[DataProvider('barometerProvider')]
    public function testBarometricAltitudeIsRecognisedByTheListedSensors(string $file, bool $isBarometric): void
    {
        $this->convertAndParse($file);

        $this->assertSame($isBarometric, $this->Container->ContinuousData->IsAltitudeDataBarometric);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function barometerProvider(): iterable
    {
        yield 'Fenix 3 with barometer' => ['fit/Fenix-3-with-runscribe-v1-38.fit', true];
        yield 'FR265 with barometer' => ['fit/FR265-with-self-evaluation.fit', true];
        yield 'FR630 without barometer' => ['fit/FR630-with-lth.fit', false];
        yield 'Zwift without list of sensors' => ['fit/Zwift-bad-training-effect.fit', false];
    }

    #[TestWith(['24.0 m', 24.0])]
    #[TestWith(['24.8 m', 24.8])]
    #[TestWith(['-2.6 m', -2.6])]
    #[TestWith(['24 m', 24])]
    public function testDecimalsOfAltitudeAreKept(string $altitude, float|int $expected): void
    {
        $this->parseConvertedFit(
            "= TYPE=0 NAME=file_id NUMBER=0\n--- time_created=0=2026-06-01T10:00:00Z\n--- type=4=activity\n==\n"
            . "= TYPE=6 NAME=record NUMBER=20\n--- timestamp=0=2026-06-01T10:00:05Z\n--- enhanced_altitude=1={$altitude}\n==\n"
        );

        $this->assertSame([$expected], $this->Container->ContinuousData->Altitude);
    }

    #[DataProvider('enhancedAltitudeProvider')]
    public function testEnhancedAltitudeIsOnlyBarometricWithoutContradictingSensors(string $sensors, bool $isBarometric): void
    {
        $this->parseConvertedFit(
            "= TYPE=0 NAME=file_id NUMBER=0\n--- time_created=0=2026-06-01T10:00:00Z\n--- type=4=activity\n==\n"
            . $sensors
            . "= TYPE=6 NAME=record NUMBER=20\n--- timestamp=0=2026-06-01T10:00:05Z\n--- enhanced_altitude=2620=24.0 m\n==\n"
        );

        $this->assertEquals([24.0], $this->Container->ContinuousData->Altitude);
        $this->assertSame($isBarometric, $this->Container->ContinuousData->IsAltitudeDataBarometric);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function enhancedAltitudeProvider(): iterable
    {
        yield 'no sensors listed' => ['', true];
        yield 'only GPS listed' => ["= TYPE=3 NAME=device_info NUMBER=23\n--- device_type=0=0\n--- source_type=5=local\n==\n", false];
        yield 'barometer listed before GPS' => [
            "= TYPE=3 NAME=device_info NUMBER=23\n--- device_type=4=4\n--- source_type=5=local\n==\n"
            . "= TYPE=3 NAME=device_info NUMBER=23\n--- device_type=0=0\n--- source_type=5=local\n==\n",
            true,
        ];
    }

    public function testBarometerIsKnownInAllSessionsOfTheFile(): void
    {
        $record = "= TYPE=6 NAME=record NUMBER=20\n--- timestamp=0=2026-06-01T10:%s:00Z\n--- altitude=2620=24.0 m\n==\n";

        $this->parseConvertedFit(
            "= TYPE=0 NAME=file_id NUMBER=0\n--- time_created=0=2026-06-01T10:00:00Z\n--- type=4=activity\n==\n"
            . "= TYPE=3 NAME=device_info NUMBER=23\n--- device_type=4=4\n--- source_type=5=local\n==\n"
            . sprintf($record, '01')
            . "= TYPE=4 NAME=sport NUMBER=12\n--- sport=1=running\n==\n"
            . sprintf($record, '30')
        );

        $this->assertSame([true, true], array_map(
            static fn (ActivityDataContainer $container): ?bool => $container->ContinuousData->IsAltitudeDataBarometric,
            $this->Containers
        ));
    }
}
