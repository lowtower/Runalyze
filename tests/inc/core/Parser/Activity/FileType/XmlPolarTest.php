<?php

declare(strict_types=1);

namespace Runalyze\Tests\Parser\Activity\FileType;

use Runalyze\Parser\Activity\FileType\XmlPolar;
use Runalyze\Util\LocalTime;

#[\PHPUnit\Framework\Attributes\Group('import')]
final class XmlPolarTest extends AbstractActivityParserTestCase
{
    /**
     * @var XmlPolar
     */
    protected $Parser;

    protected function setUp(): void
    {
        $this->Parser = new XmlPolar();
    }

    public function testStandardFile(): void
    {
        $this->parseFile($this->Parser, 'xml/Polar.xml');

        $this->assertSame('2013-03-24 11:33', LocalTime::date('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(60, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(6.6, $this->Container->ActivityData->Distance, 0.001);
        $this->assertEquals(48 * 60 + 49, $this->Container->ActivityData->Duration);
        $this->assertSame(725, $this->Container->ActivityData->EnergyConsumption);
        $this->assertEqualsWithDelta(156, $this->Container->ActivityData->AvgHeartRate, 0.5);
        $this->assertSame(179, $this->Container->ActivityData->MaxHeartRate);

        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
    }

    public function testFileWithArrays(): void
    {
        $this->parseFile($this->Parser, 'xml/Polar-with-arrays.xml');

        $this->assertSame('2014-09-07 09:58', LocalTime::date('Y-m-d H:i', $this->Container->Metadata->getTimestamp()));
        $this->assertSame(120, $this->Container->Metadata->getTimezoneOffset());

        $this->assertEqualsWithDelta(20.05, $this->Container->ActivityData->Distance, 0.001);
        $this->assertEqualsWithDelta(7740, $this->Container->ActivityData->Duration, 0.5);
        $this->assertSame(2015, $this->Container->ActivityData->EnergyConsumption);
        $this->assertEqualsWithDelta(157, $this->Container->ActivityData->AvgHeartRate, 0.5);
        $this->assertSame(173, $this->Container->ActivityData->MaxHeartRate);

        $this->assertNotEmpty($this->Container->ContinuousData->Distance);
        $this->assertNotEmpty($this->Container->ContinuousData->HeartRate);
        $this->assertNotEmpty($this->Container->ContinuousData->Altitude);

        $this->assertEqualsWithDelta(20.049, end($this->Container->ContinuousData->Distance), 0.001);

        $this->checkExpectedRoundData(array_fill(0, 20, [300, 1.000]), 300, 0.001);
    }

    public function testFileWithArraysAndAdditionalCommaAtTheEnd(): void
    {
        $this->parseFile($this->Parser, 'xml/Polar-additional-comma.xml');

        $this->assertSameSize($this->Container->ContinuousData->HeartRate, $this->Container->ContinuousData->Altitude);
        $this->assertSameSize($this->Container->ContinuousData->HeartRate, $this->Container->ContinuousData->Cadence);
    }

    public function testFileWithMultipleActivities(): void
    {
        $this->parseFile($this->Parser, 'xml/Multiple-Polar.xml');

        $this->assertCount(6, $this->Containers);

        $this->assertEquals(
            LocalTime::mktime(7, 9, 34, 5, 11, 2011),
            $this->Containers[0]->Metadata->getTimestamp()
        );
        $this->assertEqualsWithDelta(17.1, $this->Containers[0]->ActivityData->Distance, PHP_FLOAT_EPSILON);

        $this->assertEquals(
            LocalTime::mktime(17, 31, 19, 5, 11, 2011),
            $this->Containers[1]->Metadata->getTimestamp()
        );
        $this->assertEqualsWithDelta(16.7, $this->Containers[1]->ActivityData->Distance, PHP_FLOAT_EPSILON);

        $this->assertEquals(
            LocalTime::mktime(7, 14, 49, 5, 12, 2011),
            $this->Containers[2]->Metadata->getTimestamp()
        );
        $this->assertEqualsWithDelta(17.0, $this->Containers[2]->ActivityData->Distance, PHP_FLOAT_EPSILON);

        $this->assertEquals(
            LocalTime::mktime(17, 35, 32, 5, 12, 2011),
            $this->Containers[3]->Metadata->getTimestamp()
        );
        $this->assertEqualsWithDelta(16.5, $this->Containers[3]->ActivityData->Distance, PHP_FLOAT_EPSILON);

        $this->assertEquals(
            LocalTime::mktime(7, 12, 15, 5, 13, 2011),
            $this->Containers[4]->Metadata->getTimestamp()
        );

        $this->assertEquals(
            LocalTime::mktime(17, 5, 28, 5, 13, 2011),
            $this->Containers[5]->Metadata->getTimestamp()
        );
    }

    public function testFileWithLapsWithoutDistance(): void
    {
        $this->parseFile($this->Parser, 'xml/Polar-lap-without-distance.xml');

        $this->assertCount(2, $this->Containers);

        // First activity: cycling
        $this->assertEqualsWithDelta(3011, $this->Containers[0]->ActivityData->Duration, 0.5);
        $this->assertEqualsWithDelta(149, $this->Containers[0]->ActivityData->AvgHeartRate, 0.5);
        $this->assertEquals(188, $this->Containers[0]->ActivityData->MaxHeartRate);
        $this->assertEquals(643, $this->Containers[0]->ActivityData->EnergyConsumption);
        $this->assertNull($this->Containers[0]->ActivityData->Distance);

        $this->assertNotEmpty($this->Containers[0]->ContinuousData->HeartRate);
        $this->assertEmpty($this->Containers[0]->ContinuousData->Distance);

        // First activity: running
        $this->assertEqualsWithDelta(1373, $this->Containers[1]->ActivityData->Duration, 0.5);
        $this->assertEqualsWithDelta(159, $this->Containers[1]->ActivityData->AvgHeartRate, 0.5);
        $this->assertEquals(180, $this->Containers[1]->ActivityData->MaxHeartRate);
        $this->assertEquals(326, $this->Containers[1]->ActivityData->EnergyConsumption);
        $this->assertNull($this->Containers[1]->ActivityData->Distance);

        $this->assertNotEmpty($this->Containers[1]->ContinuousData->HeartRate);
        $this->assertEmpty($this->Containers[1]->ContinuousData->Distance);
    }
}
