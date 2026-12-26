<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Parser;

use App\Services\Import\Parser\Hrm;
use PHPUnit\Framework\Attributes\DataProvider;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class HrmTest extends AbstractActivityParserTestCase
{
    protected Hrm $Parser;

    protected function setUp(): void
    {
        $this->Parser = new Hrm();
    }

    public function testSimpleExampleFile(): void
    {
        $this->parseFile($this->Parser, 'hrm/12011801.hrm');

        $this->assertSame('2012-01-18 11:31', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        $this->assertSame(59 * 60 + 39.1, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(9.76, $this->Container->ActivityData->Distance, 0.01);
        $this->assertEqualsWithDelta(133, $this->Container->ActivityData->AvgHeartRate, 0.5);
        $this->assertSame(144, $this->Container->ActivityData->MaxHeartRate);
        $this->assertEqualsWithDelta(83, $this->Container->ActivityData->AvgCadence, 0.5);

        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);

        $this->checkExpectedRoundData([
            [363, 1.009],
            [359, 1.012],
            [358, 1.015],
            [365, 1.017],
            [404, 1.021],
            [371, 1.014],
            [360, 1.015],
            [356, 1.023],
            [370, 1.018],
        ], 0.5, 0.001);
    }

    public function testFileWithoutPaceData(): void
    {
        $this->parseFile($this->Parser, 'hrm/15031101.spinning.hrm');

        $this->assertSame('2015-03-11 20:18', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        $this->assertSame(61 * 60 + 29.1, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(0.0, $this->Container->ActivityData->Distance, PHP_FLOAT_EPSILON);

        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
    }

    public function testFileWithoutPaceDataAgain(): void
    {
        $this->parseFile($this->Parser, 'hrm/15031801.spinning.hrm');

        $this->assertSame('2015-03-18 20:15', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        $this->assertSame(63 * 60 + 34.8, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(0.0, $this->Container->ActivityData->Distance, PHP_FLOAT_EPSILON);

        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
    }

    public function testFileWithRRData(): void
    {
        $this->parseFile($this->Parser, 'hrm/hrv.hrm');

        $this->assertSame('2012-08-08 18:09', gmdate('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertSame(2 * 60 + 13.3, $this->Container->ActivityData->Duration);
        $this->assertEqualsWithDelta(93, $this->Container->ActivityData->AvgHeartRate, 3);

        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->RRIntervals);
    }

    #[DataProvider('imperialModeProvider')]
    public function testImperialUnitsAreConverted(string $mode): void
    {
        $this->parseFileContent(
            $this->Parser,
            "[Params]\n{$mode}\nDate=20120118\nStartTime=11:31:15.0\nLength=00:02:00.0\nInterval=60\n[HRData]\n120\t250\t10000\n130\t250\t10000\n",
            false
        );

        $this->assertEqualsWithDelta([0.67056, 1.34112], $this->Container->ContinuousData->Distance, 0.000001);
        $this->assertEquals([3048, 3048], $this->Container->ContinuousData->Altitude);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function imperialModeProvider(): iterable
    {
        yield 'Mode' => ['Mode=101'];
        yield 'SMode' => ['SMode=101000010'];
    }
}
